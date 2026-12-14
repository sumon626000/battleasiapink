<?php

namespace App\Console\Commands;

use App\Support\M17\Translations;
use Illuminate\Console\Command;

/**
 * Module 17 — copy the web apps' bundled locale JSON into resources/i18n/<app>/ so the translation manager works on the
 * server (where the app sources are not deployed). Run locally before bundling a deploy; `--report` prints coverage.
 */
class M17I18nSync extends Command
{
    protected $signature = 'ba:i18n-sync {--report : only print missing-key counts}';

    protected $description = 'M17: sync web app locale files into resources/i18n and report missing keys';

    public function handle(): int
    {
        foreach (Translations::APPS as $app => $folder) {
            $src = base_path("../{$folder}/src/locales");
            if (! $this->option('report')) {
                if (! is_dir($src)) {
                    $this->warn("{$app}: source {$src} not found, skipped");

                    continue;
                }
                $dst = resource_path("i18n/{$app}");
                @mkdir($dst, 0775, true);
                foreach (glob("{$src}/*.json") as $f) {
                    $json = json_decode((string) file_get_contents($f), true);
                    if (is_array($json)) {
                        file_put_contents($dst.'/'.basename($f), json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
                    }
                }
            }
            foreach (['en', 'bn', 'hi', 'ur', 'zh'] as $l) {
                $s = Translations::stats($app, $l);
                $this->line(sprintf('%-6s %-3s total=%-5d missing=%-5d overrides=%-4d coverage=%s%%', $app, $l, $s['total'], $s['missing'], $s['overrides'], $s['coverage']));
            }
        }

        return self::SUCCESS;
    }
}
