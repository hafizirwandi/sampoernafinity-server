<?php

namespace App\Http\Controllers;

use App\Support\DesktopRelease;
use Illuminate\Http\RedirectResponse;

class DesktopDownloadController extends Controller
{
    /**
     * Stable links to the newest build per platform (and variant, e.g. Intel
     * vs Apple Silicon), so the landing page and anything shared elsewhere
     * never has to change between releases.
     */
    public function download(string $platform, ?string $variant = null): RedirectResponse
    {
        $release = DesktopRelease::latest($platform);
        $file = $release ? ($variant ? ($release['files'][$variant] ?? null) : reset($release['files'])) : null;

        if (! $file) {
            return redirect()
                ->to(route('landing').'#download')
                ->with('download_status', __('member.download.not_ready'));
        }

        return redirect()->away($file['url']);
    }

    public function windows(): RedirectResponse
    {
        return $this->download('windows');
    }
}
