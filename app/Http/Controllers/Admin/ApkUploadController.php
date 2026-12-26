<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ApkRelease;
use Illuminate\Http\Request;

class ApkUploadController extends Controller
{
    public function start(Request $request, ApkRelease $apks)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255', 'regex:/\.apk$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:'.ApkRelease::MAX_BYTES],
        ]);

        return response()->json($apks->start((int) $data['size']));
    }

    public function chunk(Request $request, string $id, ApkRelease $apks)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:1024'],
        ]);
        $apks->storeChunk($id, (int) $data['index'], $request->file('chunk')->getRealPath());

        return response()->json(['ok' => true]);
    }

    public function finish(Request $request, string $id, ApkRelease $apks)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);
        $info = $apks->finish($id);
        $apks->assertNotDowngrade($info);

        return response()->json($info);
    }
}
