#!/usr/bin/env bash
# Benchmark only (branch bench/php-runtime): seeds one PostgreSQL database,
# then serves it with each image in turn (2 CPUs, 1 GB) and measures it with k6.
set -euo pipefail

OUT="${OUT:-$PWD/bench-out}"
DUR="${DUR:-20s}"
WARM="${WARM:-5s}"
LEVELS="${LEVELS:-1 10 50}"
K6=grafana/k6:1.8.3
PG=postgres:18-trixie
mkdir -p "$OUT"
chmod 777 "$OUT"

APP_KEY="base64:$(openssl rand -base64 32)"
ENVS=(
    -e "APP_KEY=$APP_KEY" -e APP_URL=http://localhost:8080
    -e DB_HOST=pg -e DB_PORT=5432 -e DB_DATABASE=teme_bench -e DB_BENCH_DATABASE=teme_bench
    -e DB_USERNAME=teme -e DB_PASSWORD=bench -e SESSION_SECURE_COOKIE=false
    -e PAGE_CACHE_DRIVER=static -e LOG_LEVEL=warning -e PAGE_CACHE_WARM=false
)

log() { echo "::group::$*" >&2; }
endlog() { echo "::endgroup::" >&2; }

docker network create bench >/dev/null 2>&1 || true
docker rm -f pg >/dev/null 2>&1 || true
docker run -d --name pg --network bench -e POSTGRES_USER=teme -e POSTGRES_PASSWORD=bench -e POSTGRES_DB=teme_bench "$PG" >/dev/null
for _ in $(seq 1 60); do docker exec pg pg_isready -U teme -d teme_bench >/dev/null 2>&1 && break; sleep 2; done
sleep 3

log "Seed"
docker run --rm --network bench "${ENVS[@]}" teme:fpm php artisan teme:bench:seed \
    --items="${ITEMS:-20000}" --media="${MEDIA:-5000}" --comments=5000 --redirects=1000 --not-found=1000 --ai-activity=10000
psql() { docker exec -i pg psql -U teme -d teme_bench -qAt "$@"; }
psql -c "INSERT INTO settings (group_key, overrides) VALUES ('seo', '{\"api_enabled\": true}') ON CONFLICT (group_key) DO UPDATE SET overrides = settings.overrides || '{\"api_enabled\": true}'"
psql -c "VACUUM ANALYZE"
docker run --rm --network bench "${ENVS[@]}" teme:fpm php artisan cache:clear
ARTICLE_PATH="$(psql -c "SELECT p.path FROM paths p JOIN contents c ON c.id = p.target_id WHERE p.target_type = 'content' AND p.is_current AND c.status = 'published' AND c.type = 'post' AND c.deleted_at IS NULL ORDER BY c.published_at DESC LIMIT 1")"
CONTENT_ID="$(psql -c "SELECT id FROM contents WHERE type = 'post' AND status = 'published' AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 1")"
echo "article path: $ARTICLE_PATH, content: $CONTENT_ID" >&2
endlog

stats_sample() { # name label: one docker stats line per container, appended
    docker stats --no-stream --format '{{.Name}} {{.CPUPerc}} {{.MemUsage}}' 2>/dev/null | sed "s#^#$2 #" >> "$OUT/$1-stats.txt" || true
}
stats_loop() { while :; do stats_sample "$1" load; done; }

wait_up() {
    for _ in $(seq 1 90); do
        [ "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/up || true)" = 200 ] && return 0
        sleep 2
    done
    docker logs app 2>&1 | tail -80 >&2
    return 1
}

start_app() { # image cache(true|false) [extra docker args...]
    local image="$1" cache="$2"; shift 2
    docker rm -f app >/dev/null 2>&1 || true
    docker run -d --name app --network bench -p 8080:8080 --cpus 2 --memory 1g \
        "${ENVS[@]}" -e "PAGE_CACHE_ENABLED=$cache" "$@" "$image" >/dev/null
    wait_up
}

login() { # email -> prints a Cookie header
    local jar; jar="$(mktemp)"
    curl -s -c "$jar" -b "$jar" -o /dev/null http://localhost:8080/admin/login
    local xsrf; xsrf="$(awk '$6 == "XSRF-TOKEN" {print $7}' "$jar" | python3 -c 'import sys,urllib.parse; print(urllib.parse.unquote(sys.stdin.read().strip()))')"
    local code; code="$(curl -s -c "$jar" -b "$jar" -o /dev/null -w '%{http_code}' -X POST http://localhost:8080/admin/login \
        -H "X-XSRF-TOKEN: $xsrf" -H 'Content-Type: application/json' -H 'Accept: application/json' -H 'X-Requested-With: XMLHttpRequest' \
        -d "{\"email\":\"$1\",\"password\":\"bench-password-never-used\"}")"
    echo "login $1: $code" >&2
    awk 'NF >= 7 && $1 !~ /^#/ || $1 ~ /^#HttpOnly_/ {print $6"="$7}' "$jar" | paste -sd';' - | sed 's/;/; /g'
}

k6run() { # tag url vus [cookie]
    local tag="$1" url="$2" vus="$3" cookie="${4:-}"
    docker run --rm --network host -v "$PWD/bench:/bench:ro" "$K6" run --quiet --no-summary -e URL="$url" -e VUS=5 -e DURATION="$WARM" -e COOKIE="$cookie" /bench/load.js >/dev/null 2>&1 || true
    docker run --rm --network host -u "$(id -u)" -v "$PWD/bench:/bench:ro" -v "$OUT:/out" "$K6" run --quiet \
        -e OUTFILE="/out/$tag.json" -e URL="$url" -e VUS="$vus" -e DURATION="$DUR" -e COOKIE="$cookie" /bench/load.js >> "$OUT/k6.log" 2>&1 || true
}

measure_image() { # name image [extra docker args...]
    local name="$1" image="$2"; shift 2
    log "$name: start without the page cache"
    start_app "$image" false "$@"
    sleep 10
    for _ in 1 2 3 4 5; do stats_sample "$name" idle-boot; sleep 1; done

    local admin editor
    admin="$(login admin@bench.test)"
    editor="$(login editor@bench.test)"
    local article="http://localhost:8080/$ARTICLE_PATH"
    local final; final="$(curl -s -o /dev/null -w '%{url_effective}' -L "$article")"
    article="${final:-$article}"
    local list="http://localhost:8080/admin/posts"
    [ "$(curl -s -o /dev/null -w '%{http_code}' -H "Cookie: $admin" "$list")" = 200 ] || list="http://localhost:8080/admin/post"
    local editor_url="http://localhost:8080/admin/content/$CONTENT_ID/edit"
    {
        echo "$name urls:"
        for u in http://localhost:8080/up http://localhost:8080/ "$article" "http://localhost:8080/api/v1/items"; do
            echo "  $(curl -s -o /dev/null -w '%{http_code}' "$u") $u"
        done
        for u in "$list" "$editor_url"; do
            echo "  $(curl -s -o /dev/null -w '%{http_code}' -H "Cookie: $admin" "$u") $u (admin)"
        done
    } | tee -a "$OUT/urls.txt" >&2
    endlog

    log "$name: load without the page cache"
    stats_loop "$name" & local sampler=$!
    for vus in $LEVELS; do
        k6run "$name-up-$vus" http://localhost:8080/up "$vus"
        k6run "$name-home_miss-$vus" http://localhost:8080/ "$vus"
        k6run "$name-article_miss-$vus" "$article" "$vus"
        k6run "$name-api_list-$vus" http://localhost:8080/api/v1/items "$vus"
        k6run "$name-admin_list-$vus" "$list" "$vus" "$admin"
        k6run "$name-editor-$vus" "$editor_url" "$vus" "$admin"
    done
    kill "$sampler" 2>/dev/null || true; wait "$sampler" 2>/dev/null || true
    sleep 60
    for _ in 1 2 3 4 5; do stats_sample "$name" idle-after; sleep 1; done
    endlog

    log "$name: two people, alternating"
    local ok=0 bad=0
    for i in $(seq 1 100); do
        for who in admin editor; do
            local cookie mine other
            if [ "$who" = admin ]; then cookie="$admin"; mine="admin@bench.test"; other="editor@bench.test"; else cookie="$editor"; mine="editor@bench.test"; other="admin@bench.test"; fi
            body="$(curl -s -H "Cookie: $cookie" http://localhost:8080/admin/account/profile)"
            if grep -q "$mine" <<<"$body" && ! grep -q "$other" <<<"$body"; then ok=$((ok + 1)); else bad=$((bad + 1)); fi
        done
    done
    # The same, 8 at a time, so requests from both people share workers.
    seq 1 200 | xargs -P 8 -I{} sh -c 'if [ $(({} % 2)) = 0 ]; then c="$1"; m="admin@bench.test"; o="editor@bench.test"; else c="$2"; m="editor@bench.test"; o="admin@bench.test"; fi; b="$(curl -s -H "Cookie: $c" http://localhost:8080/admin/account/profile)"; if echo "$b" | grep -q "$m" && ! echo "$b" | grep -q "$o"; then echo ok; else echo bad; fi' _ "$admin" "$editor" > "$OUT/$name-parallel-people.txt"
    echo "$name people: sequential ok=$ok bad=$bad; parallel ok=$(grep -c ok "$OUT/$name-parallel-people.txt") bad=$(grep -c bad "$OUT/$name-parallel-people.txt" || true)" | tee -a "$OUT/people.txt" >&2
    endlog

    log "$name: start with the page cache"
    start_app "$image" true "$@"
    curl -s -o /dev/null "$article"; curl -s -o /dev/null "$article"
    echo "$name cache hit header: $(curl -s -D - -o /dev/null "$article" | tr -d '\r' | grep -i '^x-teme-cache' || echo none)" | tee -a "$OUT/urls.txt" >&2
    for vus in $LEVELS; do
        k6run "$name-article_hit-$vus" "$article" "$vus"
    done
    docker rm -f app >/dev/null
    endlog
}

VARIANTS=" ${VARIANTS:-fpm franken octane nginx_octane nginx_octane_small valkey} "
want() { case "$VARIANTS" in *" $1 "*) return 0 ;; *) return 1 ;; esac; }

want fpm && measure_image fpm teme:fpm -e PHP_FPM_PM_MAX_CHILDREN=10
want franken && measure_image franken teme:franken -e FRANKEN_MODE=classic
want octane && measure_image octane teme:octane -e FRANKEN_MODE=worker
want nginx_octane && measure_image nginx_octane teme:nginx-octane
want nginx_octane_small && measure_image nginx_octane_small teme:nginx-octane -e OCTANE_WORKERS=2 -e OCTANE_THREADS=3 -e OCTANE_MAX_REQUESTS=250

if want valkey; then
# Valkey for the cache, sessions and the queue; the page cache stays on files.
VALKEY=valkey/valkey:9.2.1
docker rm -f valkey >/dev/null 2>&1 || true
docker run -d --name valkey --network bench --cpus 1 --memory 256m "$VALKEY" >/dev/null
sleep 3
VK=(-e CACHE_STORE=redis -e SESSION_DRIVER=redis -e QUEUE_CONNECTION=redis -e REDIS_HOST=valkey)
measure_image fpm_valkey teme:fpm -e PHP_FPM_PM_MAX_CHILDREN=10 "${VK[@]}"
measure_image octane_valkey teme:octane -e FRANKEN_MODE=worker "${VK[@]}"

log "Page cache in Valkey: a hit through PHP"
start_app teme:fpm true -e PHP_FPM_PM_MAX_CHILDREN=10 "${VK[@]}" -e PAGE_CACHE_DRIVER=redis
article="$(curl -s -o /dev/null -w '%{url_effective}' -L "http://localhost:8080/$ARTICLE_PATH")"
curl -s -o /dev/null "$article"; curl -s -o /dev/null "$article"
echo "fpm_pagecache_valkey cache header: $(curl -s -D - -o /dev/null "$article" | tr -d '\r' | grep -i '^x-teme-cache' || echo none)" | tee -a "$OUT/urls.txt" >&2
for vus in $LEVELS; do k6run "fpm_pagecache_valkey-article_hit-$vus" "$article" "$vus"; done
stats_sample fpm_pagecache_valkey idle-after
docker rm -f app >/dev/null
endlog

log "Queue: 2,000 small jobs, one worker"
docker run --rm --network bench --cpus 2 --memory 1g "${ENVS[@]}" teme:fpm php artisan teme:bench:jobs 2000 | tail -1 | tee -a "$OUT/queue.txt" >&2
docker run --rm --network bench --cpus 2 --memory 1g "${ENVS[@]}" "${VK[@]}" teme:fpm php artisan teme:bench:jobs 2000 | tail -1 | tee -a "$OUT/queue.txt" >&2
docker exec valkey valkey-cli info memory | grep -E "used_memory_human|used_memory_peak_human" | tr -d '\r' >> "$OUT/queue.txt" || true
endlog

fi

{
    docker run --rm --entrypoint /usr/local/bin/php teme:franken -r 'echo "PHP ".PHP_VERSION."
";' || true
    docker run --rm --entrypoint frankenphp teme:franken version || true
    docker run --rm --entrypoint sh teme:octane -c 'grep -A3 "\"name\": \"laravel/octane\"" /var/www/html/composer.lock | grep version' || true
    docker run --rm --entrypoint nginx teme:fpm -v 2>&1 || true
    docker exec valkey valkey-server --version || true
    docker exec pg postgres --version || true
    grep -m1 "model name" /proc/cpuinfo || true
    nproc; free -h | head -2; uname -r
} > "$OUT/versions.txt" 2>&1
python3 bench/summarize.py "$OUT"
