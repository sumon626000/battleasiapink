<?php

namespace App\Console\Commands;

use App\Support\M17\Seo;
use Illuminate\Console\Command;

/** Module 17 — write robots.txt + sitemap.xml as static files (fallback when the host cannot rewrite them to Laravel). */
class M17SeoStatic extends Command
{
    protected $signature = 'ba:seo-static {dir : docroot to write into (e.g. ../public_html)}';

    protected $description = 'M17: write robots.txt and sitemap.xml into a docroot';

    public function handle(): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/');
        if (! str_starts_with($dir, '/')) {
            $dir = base_path($dir);
        }
        if (! is_dir($dir) || ! is_writable($dir)) {
            $this->error("Not a writable directory: {$dir}");

            return self::FAILURE;
        }
        $host = parse_url(Seo::base(), PHP_URL_HOST) ?: 'battleasia.gg';
        file_put_contents("{$dir}/robots.txt", Seo::robots($host));
        file_put_contents("{$dir}/sitemap.xml", Seo::sitemap());
        $this->info("Wrote {$dir}/robots.txt and {$dir}/sitemap.xml");

        return self::SUCCESS;
    }
}
