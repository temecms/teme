<?php

/**
 * Tools › AI activity as a CSV file (issue 206): a line for each request the
 * screen's filters leave, newest first, its headings in the admin's
 * language. It reads the list a batch at a time, so a long record never sits
 * in memory, and holds no request's words, since the record keeps none.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Queries;

use App\Domain\Support\Csv;
use Carbon\CarbonImmutable;
use Teme\Contracts\Settings\SettingsReader;

final readonly class AiActivityExport
{
    public function __construct(private AiActivityList $list, private SettingsReader $settings) {}

    /**
     * Returns the file's lines, each ending in a newline: the headings, then
     * the requests. A cost nobody knows is an empty cell, never 0.
     *
     * @return iterable<string>
     */
    public function lines(AiActivityRequest $request): iterable
    {
        $zone = $this->settings->string('general', 'timezone');

        yield Csv::line([
            __('When (:zone)', ['zone' => $zone]), __('Person'), __('Task'), __('Option'), __('Plugin'), __('Item'), __('Result'),
            __('Service'), __('Model'), __('Tokens in'), __('Tokens out'), __('Web searches'), __('Cost (US dollars)'), __('Seconds'),
        ]);

        foreach ($this->list->every($request) as $row) {
            $tokens = $row['tokens'];

            yield Csv::line([
                CarbonImmutable::parse($row['at'])->setTimezone($zone)->format('Y-m-d H:i:s'),
                $row['person']['name'] ?? __('A removed person'),
                $row['task']['label'],
                $row['variant']['label'] ?? '',
                $row['plugin']['label'] ?? '',
                $row['subject']['title'] ?? '',
                $row['outcome']['label'],
                $row['provider'] ?? '',
                $row['model'] ?? '',
                (string) ($tokens['input'] + $tokens['cacheRead'] + $tokens['cacheWrite']),
                (string) $tokens['output'],
                (string) $row['searches'],
                $row['costMicrounits'] === null ? '' : number_format($row['costMicrounits'] / 1_000_000, 6, '.', ''),
                number_format($row['latencyMs'] / 1000, 1, '.', ''),
            ]);
        }
    }
}
