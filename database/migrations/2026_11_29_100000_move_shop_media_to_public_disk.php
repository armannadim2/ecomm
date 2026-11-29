<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Photos uploaded in the admin (campaign banners, product images) were saved on the private "local"
     * disk, which visitors cannot open. Move them to the public disk, where the shop expects them.
     */
    public function up(): void
    {
        $private = Storage::disk('local');
        $public = Storage::disk('public');

        DB::table('media')->where('disk', 'local')->orderBy('id')->each(function ($media) use ($private, $public) {
            $dir = (string) $media->id;

            foreach ($private->allFiles($dir) as $file) {
                $public->put($file, $private->get($file));
            }

            DB::table('media')->where('id', $media->id)->update([
                'disk' => 'public',
                'conversions_disk' => 'public',
            ]);

            $private->deleteDirectory($dir);
        });
    }

    public function down(): void
    {
        // Files stay where they are: public is the right place for them.
    }
};
