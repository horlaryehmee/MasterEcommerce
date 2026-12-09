<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\OrderDownload;
use App\Services\DigitalFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * /download/{token}: a buyer's private download link (from their order page or
 * email). Works only while the order is paid and not cancelled, within the
 * product's download limit and expiry. Files are streamed from the private
 * disk as attachments; links redirect to their external address.
 */
class DownloadController extends Controller
{
    public function __construct(protected DigitalFiles $files) {}

    public function show(Request $request, string $token): Response
    {
        $download = OrderDownload::query()->where('token', $token)->with(['order', 'file'])->firstOrFail();
        $back = fn (string $message) => redirect()->to($download->order->url())->with('error', $message);

        if ($problem = $download->problem()) {
            return $back($problem);
        }
        // Link checkers and previews ask with HEAD: answer without using a download.
        if ($request->isMethod('HEAD')) {
            return response('', 200, ['Cache-Control' => 'private, no-store']);
        }

        $file = $download->file;
        if (! $file->isLink() && ! $this->files->exists($file->path)) {
            Log::error('Digital file missing from storage', ['product_file' => $file->id, 'order' => $download->order->number]);

            return $back('This file is temporarily unavailable. Please contact us and we’ll send it to you.');
        }

        // Count it atomically, so two clicks at once can't go past the limit.
        $counted = OrderDownload::query()->whereKey($download->id)
            ->when($download->download_limit !== null, fn ($q) => $q->where('download_count', '<', $download->download_limit))
            ->update(['download_count' => DB::raw('download_count + 1'), 'last_downloaded_at' => now()]);
        if (! $counted) {
            return $back('You’ve used all the downloads for this file. Contact us if you need it again.');
        }

        return $file->isLink()
            ? redirect()->away($file->url)
            : $this->files->download($file->path, $file->original_name ?: $file->name);
    }
}
