# Benchmark only: nginx in front, as today (Teme's static page-cache maps),
# proxying PHP over HTTP to a FrankenPHP Octane worker in the same container.
FROM teme:octane
USER root
RUN apt-get update && apt-get install -y --no-install-recommends nginx && rm -rf /var/lib/apt/lists/*
COPY docker/nginx/conf.d/teme-static.conf /etc/bench/teme-static.conf
COPY bench/nginx-octane.conf /etc/bench/nginx.conf
COPY bench/Caddyfile.backend /etc/bench/Caddyfile.backend
COPY --chmod=755 bench/nginx-octane-start.sh /usr/local/bin/nginx-octane-start
USER www-data
CMD ["nginx-octane-start"]
