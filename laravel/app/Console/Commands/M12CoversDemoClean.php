<?php

namespace App\Console\Commands;

use App\Models\Cover;
use App\Models\CoverUpload;
use App\Support\M12\CoverService;
use App\Support\UploadStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Module 12 — remove ONLY demo cover data (is_demo = true) and the demo asset files.
 * Real purchases are financial history: a demo cover that a real (non-demo) user bought or owns is archived, not deleted.
 */
class M12CoversDemoClean extends Command
{
    protected $signature = 'ba:covers-demo-clean {--dry-run : Only show counts}';

    protected $description = 'Delete Module 12 demo covers, categories, entitlements, purchases, uploads, reports and their files';

    public function handle(): int
    {
        $demoCovers = Cover::where('is_demo', true)->get();
        $keep = DB::table('user_covers')->where('is_demo', false)->whereIn('cover_id', $demoCovers->pluck('id'))->pluck('cover_id')
            ->merge(DB::table('cover_purchases')->where('is_demo', false)->whereIn('cover_id', $demoCovers->pluck('id'))->pluck('cover_id'))
            ->unique()->all();
        $delete = $demoCovers->whereNotIn('id', $keep);
        $uploads = CoverUpload::where('is_demo', true)->get();
        $counts = [
            'covers' => $delete->count(), 'coversArchivedInstead' => count($keep),
            'categories' => DB::table('cover_categories')->where('is_demo', true)->count(),
            'entitlements' => DB::table('user_covers')->where('is_demo', true)->count(),
            'purchases' => DB::table('cover_purchases')->where('is_demo', true)->count(),
            'uploads' => $uploads->count(), 'reports' => DB::table('cover_reports')->where('is_demo', true)->count(),
            'favorites' => DB::table('cover_favorites')->where('is_demo', true)->count(),
            'selections' => DB::table('user_cover_selections')->where('is_demo', true)->count(),
        ];
        if ($this->option('dry-run')) {
            $this->info('Dry run: '.json_encode($counts));

            return self::SUCCESS;
        }
        $affectedUsers = DB::table('user_cover_selections')->whereIn('cover_id', $delete->pluck('id'))->pluck('user_id')
            ->merge(DB::table('user_cover_selections')->where('is_demo', true)->pluck('user_id'))->unique()->all();
        DB::transaction(function () use ($delete, $keep, $uploads) {
            DB::table('cover_reports')->where('is_demo', true)->delete();
            DB::table('cover_favorites')->where('is_demo', true)->orWhereIn('cover_id', $delete->pluck('id'))->delete();
            DB::table('user_covers')->where('is_demo', true)->delete();
            DB::table('cover_purchases')->where('is_demo', true)->delete();
            DB::table('user_cover_selections')->where('is_demo', true)->delete();
            DB::table('user_cover_selections')->whereIn('cover_id', $delete->pluck('id'))->update(['cover_id' => null]);
            DB::table('cover_uploads')->whereIn('id', $uploads->pluck('id'))->delete();
            DB::table('covers')->whereIn('id', $delete->pluck('id'))->delete();
            DB::table('covers')->whereIn('id', $keep)->update(['archived_at' => now(), 'is_default' => false]);
            $usedCats = DB::table('covers')->whereNotNull('category_id')->pluck('category_id')->all();
            DB::table('cover_categories')->where('is_demo', true)->whereNotIn('id', $usedCats)->delete();
        });
        foreach ($delete as $c) {
            foreach (array_unique(array_filter([$c->image_path, $c->static_path, $c->thumb_path])) as $rel) {
                if ($abs = UploadStorage::resolve($rel)) {
                    @unlink($abs);
                }
            }
        }
        foreach ($uploads as $u) {
            foreach ([$u->original_path, $u->processed_path, $u->static_path, $u->thumb_path] as $rel) {
                if ($abs = CoverService::privatePath((string) $rel)) {
                    @unlink($abs);
                }
            }
            foreach (array_unique(array_filter([$u->public_path, $u->public_static_path, $u->public_thumb_path])) as $rel) {
                if ($abs = UploadStorage::resolve($rel)) {
                    @unlink($abs);
                }
            }
        }
        foreach ($affectedUsers as $uid) {
            CoverService::refreshMirror((int) $uid);
        }
        $this->info('M12 covers demo cleanup: '.json_encode($counts));

        return self::SUCCESS;
    }
}
