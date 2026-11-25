<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class TrackingController extends Controller
{
    public function track($uuid)
    {
        if (is_string($uuid) && $uuid !== '') {
            DB::table('prospecto_organizacion')
                ->where('tracking_uuid', $uuid)
                ->increment('open_count', 1, [
                    'opened_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        // Píxel transparente de 1x1 (GIF)
        $pixel = base64_decode('R0lGODlhAQABAJAAAP8AAAAAACH5BAUQAAAALAAAAAABAAEAAAICBAEAOw==');

        return response($pixel, 200)
            ->header('Content-Type', 'image/gif')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
