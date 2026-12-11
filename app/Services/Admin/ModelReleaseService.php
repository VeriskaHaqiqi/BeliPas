<?php

namespace App\Services\Admin;

use RuntimeException;

final class ModelReleaseService
{
    public function read(): array
    {
        $configured = config('belipas.ml.training_path');
        $root = is_string($configured) && $configured !== '' ? realpath($configured) : false;
        $path = $root ? $root.DIRECTORY_SEPARATOR.'release.json' : '';
        if (! is_file($path) || filesize($path) > 10 * 1024 * 1024) {
            throw new RuntimeException('Release model belum tersedia. Minta folder model final beserta release.json kepada PIC ML.');
        }
        $release = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($release['schema'] ?? null) !== 'belipas.model-release.v1' || empty($release['series'])
            || ! is_array($release['series']) || empty($release['files']) || ! is_array($release['files']) || empty($release['model_version'])) {
            throw new RuntimeException('Struktur release model tidak valid.');
        }
        foreach ($release['files'] as $relative => $hash) {
            $file = realpath($root.DIRECTORY_SEPARATOR.$relative);
            if (! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)
                || ! is_string($hash) || ! hash_equals($hash, hash_file('sha256', $file))) {
                throw new RuntimeException('Checksum artifact release tidak cocok.');
            }
        }
        $keys = [];
        foreach ($release['series'] as $series) {
            foreach (['commodity_code', 'market_code', 'unit', 'source_name', 'market_scope_type'] as $field) {
                if (! is_string($series[$field] ?? null) || trim($series[$field]) === '') {
                    throw new RuntimeException('Identitas seri dalam release tidak lengkap.');
                }
            }
            $key = $series['commodity_code'].'|'.$series['market_code'];
            if (! preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $series['commodity_code'])
                || ! preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $series['market_code'])
                || mb_strlen($series['unit']) > 20 || mb_strlen($series['source_name']) > 150
                || ! in_array($series['market_scope_type'], ['market', 'city', 'province', 'national'], true)) {
                throw new RuntimeException('Identitas seri release tidak valid.');
            }
            foreach (['metadata.json', ...array_map(fn ($h) => 'h'.$h.'.json', range(1, 7))] as $artifact) {
                $relative = 'models/'.$series['commodity_code'].'__'.$series['market_code'].'/'.$artifact;
                if (! isset($release['files'][$relative])) {
                    throw new RuntimeException('Artifact model H+1 sampai H+7 tidak lengkap.');
                }
            }
            if (isset($keys[$key])) {
                throw new RuntimeException('Seri release duplikat.');
            }
            $keys[$key] = true;
        }

        return $release;
    }

    public function metadata(): array
    {
        $release = $this->read();
        $root = realpath(config('belipas.ml.training_path'));
        $rows = [];
        foreach ($release['series'] as $series) {
            $relative = 'models/'.$series['commodity_code'].'__'.$series['market_code'].'/metadata.json';
            $meta = [];
            if (isset($release['files'][$relative])) {
                $meta = json_decode(file_get_contents($root.DIRECTORY_SEPARATOR.$relative), true, 512, JSON_THROW_ON_ERROR);
            }
            $rows[] = ['series' => $series, 'metadata' => $meta];
        }

        return ['release' => $release, 'rows' => $rows];
    }

    public function series(array $release, string $commodity, string $market): ?array
    {
        foreach ($release['series'] as $series) {
            if ($series['commodity_code'] === $commodity && $series['market_code'] === $market) {
                return $series;
            }
        }

        return null;
    }
}
