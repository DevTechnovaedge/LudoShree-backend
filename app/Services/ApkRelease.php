<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ApkRelease
{
    public const MAX_BYTES = 300 * 1024 * 1024;
    public const PACKAGE = 'com.app.merifactoy';
    public const CERTIFICATE = 'e9fecde93435b289169e889755fb5c71ebcd4d51938bd39fe1feba1bacdb2e87';

    public function root(): string
    {
        return config('filesystems.apk_releases_root') ?: storage_path('app/apk-releases');
    }

    public function directory(string $relative = ''): string
    {
        $dir = $this->root().($relative !== '' ? '/'.$relative : '');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->fail('The server could not create storage for the APK upload.');
        }

        return $dir;
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['site_apk_file' => $message]);
    }

    public function chunkSize(): int
    {
        $size = 1024 * 1024;
        $upload = $this->iniBytes((string) ini_get('upload_max_filesize'));
        $post = $this->iniBytes((string) ini_get('post_max_size'));
        if ($upload > 0) {
            $size = min($size, $upload);
        }
        if ($post > 0) {
            $size = min($size, max(16384, intdiv($post, 2)));
        }

        return max(16384, $size);
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g': return $number * 1073741824;
            case 'm': return $number * 1048576;
            case 'k': return $number * 1024;
            default: return $number;
        }
    }

    public function uploadDir(string $id): string
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $id)) {
            $this->fail('Invalid APK upload. Please select the APK and try again.');
        }
        $dir = $this->root().'/uploads/'.$id;
        $meta = $this->readJson($dir.'/meta.json');
        if (! $meta) {
            $this->fail('The APK upload expired or was not found. Please select the APK and try again.');
        }
        if ((int) $meta['admin'] !== (int) auth('admin')->id()) {
            abort(403);
        }

        return $dir;
    }

    public function start(int $size): array
    {
        $uploads = $this->directory('uploads');
        foreach (glob($uploads.'/*', GLOB_ONLYDIR) ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                File::deleteDirectory($old);
            }
        }

        $id = bin2hex(random_bytes(16));
        $dir = $this->directory('uploads/'.$id);
        $chunk = $this->chunkSize();
        $meta = [
            'admin' => (int) auth('admin')->id(),
            'size' => $size,
            'chunk_size' => $chunk,
            'chunks' => (int) ceil($size / $chunk),
        ];
        $this->writeJson($dir.'/meta.json', $meta);

        return ['id' => $id, 'chunk_size' => $chunk, 'chunks' => $meta['chunks']];
    }

    public function storeChunk(string $id, int $index, string $source): void
    {
        $dir = $this->uploadDir($id);
        $meta = $this->readJson($dir.'/meta.json');
        if ($index < 0 || $index >= $meta['chunks']) {
            $this->fail('Invalid APK upload part.');
        }
        $expected = min($meta['chunk_size'], $meta['size'] - $index * $meta['chunk_size']);
        if (filesize($source) !== $expected) {
            $this->fail('An APK upload part was incomplete. Please try again.');
        }
        $temp = tempnam($dir, 'part');
        if ($temp === false || ! copy($source, $temp) || ! rename($temp, $dir.'/chunk-'.$index)) {
            if ($temp && is_file($temp)) {
                @unlink($temp);
            }
            $this->fail('The server could not save the APK upload. Check available disk space.');
        }
        touch($dir);
    }

    public function finish(string $id): array
    {
        $dir = $this->uploadDir($id);
        $lock = fopen($dir.'/lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            $this->fail('The APK upload could not be locked. Please try again.');
        }
        try {
            $ready = $this->readJson($dir.'/ready.json');
            if ($ready && is_file($dir.'/assembled.apk')) {
                return $ready;
            }
            $meta = $this->readJson($dir.'/meta.json');
            $temp = $dir.'/assembling';
            $out = fopen($temp, 'wb');
            if (! $out) {
                $this->fail('The server could not assemble the APK.');
            }
            try {
                for ($i = 0; $i < $meta['chunks']; $i++) {
                    $part = $dir.'/chunk-'.$i;
                    if (! is_file($part)) {
                        $this->fail('Some APK upload parts are missing. Please upload the APK again.');
                    }
                    $in = fopen($part, 'rb');
                    if (! $in) {
                        $this->fail('The server could not read the APK upload.');
                    }
                    $copied = stream_copy_to_stream($in, $out);
                    fclose($in);
                    if ($copied !== filesize($part)) {
                        $this->fail('The server could not save the complete APK. Check available disk space.');
                    }
                }
            } finally {
                fclose($out);
            }
            clearstatcache(true, $temp);
            if (filesize($temp) !== $meta['size']) {
                @unlink($temp);
                $this->fail('The uploaded APK is incomplete. Please try again.');
            }
            try {
                $info = $this->inspect($temp);
            } catch (\Throwable $e) {
                @unlink($temp);
                throw $e;
            }
            if (! rename($temp, $dir.'/assembled.apk')) {
                $this->fail('The server could not save the APK.');
            }
            $this->writeJson($dir.'/ready.json', $info);
            for ($i = 0; $i < $meta['chunks']; $i++) {
                @unlink($dir.'/chunk-'.$i);
            }

            return $info;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Copy a validated upload into persistent storage. */
    public function publish(string $path, array $info): array
    {
        $dir = $this->directory('published');
        $name = 'admin-'.bin2hex(random_bytes(16)).'.apk';
        $temp = $dir.'/'.$name.'.tmp';
        if (! copy($path, $temp) || ! rename($temp, $dir.'/'.$name)) {
            @unlink($temp);
            $this->fail('The server could not publish the APK. Check available disk space.');
        }
        chmod($dir.'/'.$name, 0644);

        return [
            'file' => $name,
            'version' => $info['version'],
            'version_code' => $info['version_code'],
            'base_version' => $this->repositoryVersion(),
        ];
    }

    public function repositoryVersion(): string
    {
        $path = public_path('assets/apk/APP_VERSION');

        return is_file($path) ? trim((string) file_get_contents($path)) : '';
    }

    public function activeUpload(?SiteSetting $setting = null): ?array
    {
        $setting ??= site_setting();
        if (! $setting) {
            return null;
        }
        $upload = $setting->normalizedAppDetails()->uploaded_apk ?? null;
        $upload = json_decode(json_encode($upload), true);
        if (! is_array($upload) || empty($upload['file']) || ! preg_match('/^admin-[a-f0-9]{32}\.apk$/', $upload['file'])) {
            return null;
        }
        $path = $this->root().'/published/'.$upload['file'];
        if (! is_file($path)) {
            return null;
        }
        $upload['path'] = $path;

        return $upload;
    }

    public function currentFile(): string
    {
        if ($upload = $this->activeUpload()) {
            return $upload['path'];
        }
        $file = public_path('assets/apk/merifactory.apk');
        if (! is_file($file)) {
            $siteApk = site_setting()->apk_file ?? null;
            if ($siteApk) {
                $file = storage_path('app/public/site/apk/'.basename($siteApk));
            }
        }

        return $file;
    }

    public function inspect(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail('Please upload a valid Android APK file.');
        }
        try {
            $stat = $zip->statName('AndroidManifest.xml');
            if (! $stat || $stat['size'] > 10 * 1024 * 1024) {
                $this->fail('Please upload a valid Android APK file.');
            }
            $manifest = $zip->getFromName('AndroidManifest.xml');
        } finally {
            $zip->close();
        }
        if (! is_string($manifest)) {
            $this->fail('The APK manifest could not be read.');
        }

        try {
            $info = $this->manifest($manifest);
            $certificates = $this->certificates($path);
        } catch (\Throwable $e) {
            $this->fail('The APK could not be read. Please upload a valid signed Ludo Shree APK.');
        }

        if ($info['package'] !== self::PACKAGE) {
            $this->fail('This APK is not the Ludo Shree app. Upload the APK for '.self::PACKAGE.'.');
        }
        if (! $certificates || count(array_diff($certificates, [self::CERTIFICATE])) > 0) {
            $this->fail('This APK is signed with a different key, so existing users cannot install it as an update. Upload an APK signed with the current Ludo Shree release key.');
        }
        if (! preg_match('/^\d+(\.\d+){0,3}$/', $info['version'])) {
            $this->fail('The APK version could not be read. Use a version such as 1.7.8.');
        }

        return $info;
    }

    public function assertNotDowngrade(array $info): void
    {
        $current = $this->currentFile();
        if (! is_file($current)) {
            return;
        }
        try {
            $zip = new ZipArchive;
            if ($zip->open($current) !== true) {
                return;
            }
            $manifest = $zip->getFromName('AndroidManifest.xml');
            $zip->close();
            if (! is_string($manifest)) {
                return;
            }
            $existing = $this->manifest($manifest);
        } catch (\Throwable $e) {
            return;
        }
        if ($info['version_code'] < $existing['version_code'] || version_compare($info['version'], $existing['version'], '<')) {
            $this->fail('This APK is version '.$info['version'].'. The current download is version '.$existing['version'].'. Upload the same or a newer version.');
        }
    }

    private function manifest(string $data): array
    {
        if ($this->u16($data, 0) !== 0x0003) {
            throw new \RuntimeException('Invalid manifest');
        }
        $strings = [];
        $resources = [];
        $length = min(strlen($data), $this->u32($data, 4));
        for ($pos = $this->u16($data, 2); $pos + 8 <= $length;) {
            $type = $this->u16($data, $pos);
            $header = $this->u16($data, $pos + 2);
            $size = $this->u32($data, $pos + 4);
            if ($size < 8 || $pos + $size > $length) {
                throw new \RuntimeException('Invalid manifest chunk');
            }
            if ($type === 0x0001) {
                $count = $this->u32($data, $pos + 8);
                $utf8 = ($this->u32($data, $pos + 16) & 0x100) !== 0;
                $start = $pos + $this->u32($data, $pos + 20);
                for ($i = 0; $i < $count; $i++) {
                    $p = $start + $this->u32($data, $pos + $header + $i * 4);
                    if ($utf8) {
                        $this->length8($data, $p);
                        $len = $this->length8($data, $p);
                        $strings[$i] = substr($data, $p, $len);
                    } else {
                        $len = $this->u16($data, $p);
                        $p += 2;
                        if ($len & 0x8000) {
                            $len = (($len & 0x7fff) << 16) | $this->u16($data, $p);
                            $p += 2;
                        }
                        $strings[$i] = mb_convert_encoding(substr($data, $p, $len * 2), 'UTF-8', 'UTF-16LE');
                    }
                }
            } elseif ($type === 0x0180) {
                for ($p = $pos + $header, $i = 0; $p + 4 <= $pos + $size; $p += 4, $i++) {
                    $resources[$i] = $this->u32($data, $p);
                }
            } elseif ($type === 0x0102) {
                $ext = $pos + 16;
                $name = $this->u32($data, $ext + 4);
                if (($strings[$name] ?? '') === 'manifest') {
                    $info = ['package' => '', 'version' => '', 'version_code' => 0];
                    $attrStart = $ext + $this->u16($data, $ext + 8);
                    $attrSize = $this->u16($data, $ext + 10);
                    $attrCount = $this->u16($data, $ext + 12);
                    for ($i = 0; $i < $attrCount; $i++) {
                        $a = $attrStart + $i * $attrSize;
                        $attrName = $this->u32($data, $a + 4);
                        $raw = $this->u32($data, $a + 8);
                        $dataType = ord($data[$a + 15]);
                        $value = $this->u32($data, $a + 16);
                        $text = $raw !== 0xffffffff
                            ? ($strings[$raw] ?? '')
                            : ($dataType === 3 ? ($strings[$value] ?? '') : (string) $value);
                        $label = $strings[$attrName] ?? '';
                        $resource = $resources[$attrName] ?? 0;
                        if ($label === 'package') {
                            $info['package'] = $text;
                        } elseif ($resource === 0x0101021c || $label === 'versionName') {
                            $info['version'] = trim(explode('+', $text)[0]);
                        } elseif ($resource === 0x0101021b || $label === 'versionCode') {
                            $info['version_code'] = (int) $text;
                        }
                    }

                    return $info;
                }
            }
            $pos += $size;
        }
        throw new \RuntimeException('Manifest element not found');
    }

    private function certificates(string $path): array
    {
        $file = fopen($path, 'rb');
        if (! $file) {
            throw new \RuntimeException('Cannot open APK');
        }
        try {
            $size = filesize($path);
            $tailSize = min($size, 65557);
            fseek($file, $size - $tailSize);
            $tail = fread($file, $tailSize);
            $eocd = strrpos($tail, "PK\x05\x06");
            if ($eocd === false) {
                throw new \RuntimeException('Missing ZIP end');
            }
            $cd = $this->u32($tail, $eocd + 16);
            if ($cd < 24) {
                return [];
            }
            fseek($file, $cd - 24);
            $footer = fread($file, 24);
            if (substr($footer, 8) !== 'APK Sig Block 42') {
                return [];
            }
            $blockSize = unpack('P', substr($footer, 0, 8))[1];
            if ($blockSize < 24 || $blockSize > 10 * 1024 * 1024 || $blockSize + 8 > $cd) {
                throw new \RuntimeException('Invalid signing block');
            }
            fseek($file, $cd - $blockSize);
            $block = stream_get_contents($file, $blockSize - 24);
        } finally {
            fclose($file);
        }

        $certs = [];
        $end = strlen($block);
        for ($pos = 0; $pos + 12 <= $end;) {
            $pairLen = unpack('P', substr($block, $pos, 8))[1];
            if ($pairLen < 4 || $pos + 8 + $pairLen > $end) {
                throw new \RuntimeException('Invalid signing pair');
            }
            $id = $this->u32($block, $pos + 8);
            if (in_array($id, [0x7109871a, 0xf05368c0, 0x1b93ad61], true)) {
                $value = substr($block, $pos + 12, $pairLen - 4);
                $p = 0;
                $signers = $this->prefixed($value, $p);
                $s = 0;
                while ($s < strlen($signers)) {
                    $signer = $this->prefixed($signers, $s);
                    $q = 0;
                    $signed = $this->prefixed($signer, $q);
                    $r = 0;
                    $this->prefixed($signed, $r); // digests
                    $certificates = $this->prefixed($signed, $r);
                    $c = 0;
                    while ($c < strlen($certificates)) {
                        $certs[] = hash('sha256', $this->prefixed($certificates, $c));
                    }
                }
            }
            $pos += 8 + $pairLen;
        }

        return array_values(array_unique($certs));
    }

    private function prefixed(string $data, int &$pos): string
    {
        $len = $this->u32($data, $pos);
        $pos += 4;
        if ($pos + $len > strlen($data)) {
            throw new \RuntimeException('Invalid signing data');
        }
        $value = substr($data, $pos, $len);
        $pos += $len;

        return $value;
    }

    private function length8(string $data, int &$pos): int
    {
        if (! isset($data[$pos])) {
            throw new \RuntimeException('Invalid string');
        }
        $len = ord($data[$pos++]);
        if ($len & 0x80) {
            if (! isset($data[$pos])) {
                throw new \RuntimeException('Invalid string');
            }
            $len = (($len & 0x7f) << 8) | ord($data[$pos++]);
        }

        return $len;
    }

    private function u16(string $data, int $pos): int
    {
        if ($pos < 0 || $pos + 2 > strlen($data)) {
            throw new \RuntimeException('Unexpected end of APK data');
        }

        return unpack('v', substr($data, $pos, 2))[1];
    }

    private function u32(string $data, int $pos): int
    {
        if ($pos < 0 || $pos + 4 > strlen($data)) {
            throw new \RuntimeException('Unexpected end of APK data');
        }

        return unpack('V', substr($data, $pos, 4))[1];
    }

    public function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private function writeJson(string $path, array $data): void
    {
        if (file_put_contents($path, json_encode($data), LOCK_EX) === false) {
            $this->fail('The server could not save APK upload information.');
        }
    }
}
