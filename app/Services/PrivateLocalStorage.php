<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class PrivateLocalStorage
{
    public function isPrivateDisk(string $disk): bool
    {
        $config = config("filesystems.disks.{$disk}", []);
        $root = $config['root'] ?? null;

        if (
            $disk === 'public'
            || ($config['driver'] ?? null) !== 'local'
            || (bool) ($config['serve'] ?? false)
            || !is_string($root)
            || $root === ''
        ) {
            return false;
        }

        $resolvedRoot = realpath($root);
        if ($resolvedRoot === false) {
            $resolvedParent = realpath(dirname($root));
            if ($resolvedParent === false) {
                return false;
            }
            $resolvedRoot = $resolvedParent . DIRECTORY_SEPARATOR . basename($root);
        }

        $blockedRoots = [
            realpath(public_path()) ?: public_path(),
            realpath(storage_path('app/public')) ?: storage_path('app/public'),
        ];

        foreach ($blockedRoots as $blockedRoot) {
            $blockedRoot = rtrim($blockedRoot, DIRECTORY_SEPARATOR);
            if (
                $resolvedRoot === $blockedRoot
                || str_starts_with($resolvedRoot, $blockedRoot . DIRECTORY_SEPARATOR)
            ) {
                return false;
            }
        }

        return true;
    }

    public function assertDisk(string $disk, int $status = 404): void
    {
        abort_unless($this->isPrivateDisk($disk), $status, 'Le stockage doit être local et inaccessible depuis le web.');
    }

    public function assertFile(string $disk, string $path, int $status = 404): void
    {
        $this->assertDisk($disk, $status);

        // Reject traversal and absolute paths before asking the filesystem to
        // resolve the requested file. realpath also prevents symlinks inside
        // the private root from exposing files outside that root.
        abort_if(
            $path === ''
            || str_contains($path, "\0")
            || str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || preg_match('/(^|[\\\\\/])\\.\\.?([\\\\\/]|$)/', $path),
            $status
        );

        $storage = Storage::disk($disk);
        $root = realpath($storage->path(''));
        $file = realpath($storage->path($path));

        abort_unless(
            $root !== false
            && $file !== false
            && is_file($file)
            && str_starts_with($file, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR),
            $status
        );
    }
}
