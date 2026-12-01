<?php

namespace App\Services;

use App\Models\AutogenesiProduct;
use App\Models\CatalogProductSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AutogenesiImageLayout
{
    public static function dashboard(AutogenesiProduct $product): ?array
    {
        return self::dashboards($product)[0] ?? null;
    }

    public static function dashboards(AutogenesiProduct $product): array
    {
        if ($product->metadata['dashboard_selection_explicit'] ?? false) {
            return collect($product->images)->filter(fn ($image) => !empty($image['dashboard_selected']))->values()->all();
        }
        $first = collect($product->images)->first(fn ($image) => in_array($image['role'], ['cruscotto_originale', 'cruscotto_prima_dopo'], true));
        return $first ? [$first] : [];
    }

    public function update(AutogenesiProduct $product, array $data): void
    {
        $oldPath = null;
        DB::transaction(function () use ($product, $data, &$oldPath) {
            $current = $product->locked();
            $images = $current->images;
            $selected = array_column(self::dashboards($current), 'sha256');
            if (array_key_exists('order', $data)) {
                $ids = array_column($images, 'sha256');
                if (count($ids) !== count($data['order']) || array_diff($ids, $data['order']) || array_diff($data['order'], $ids)) {
                    throw ValidationException::withMessages(['layout' => 'Le foto sono cambiate. Ricarica la bozza e riprova.']);
                }
                $byId = array_column($images, null, 'sha256');
                $images = array_map(fn ($id) => $byId[$id], $data['order']);
            }
            $meta = $current->metadata;
            if ((array_key_exists('order', $data) || array_key_exists('reference_image_id', $data)) && ! ($meta['dashboard_selection_explicit'] ?? false)) {
                foreach ($images as &$image) $image['dashboard_selected'] = in_array($image['sha256'], $selected, true);
                unset($image);
                $meta['dashboard_selection_explicit'] = true;
            }
            if (array_key_exists('dashboard_image_id', $data)) {
                $id = $data['dashboard_image_id'];
                if ($id !== null && ! in_array($id, array_column($images, 'sha256'), true)) {
                    throw ValidationException::withMessages(['layout' => 'La foto selezionata è cambiata. Riprova.']);
                }
                foreach ($images as &$image) $image['dashboard_selected'] = $image['sha256'] === $id;
                unset($image);
                $meta['dashboard_selection_explicit'] = true;
            }
            if (array_key_exists('dashboard_image_ids', $data)) {
                $ids = $data['dashboard_image_ids'];
                if (array_diff($ids, array_column($images, 'sha256'))) {
                    throw ValidationException::withMessages(['layout' => 'Una foto selezionata non appartiene alla bozza.']);
                }
                foreach ($images as &$image) $image['dashboard_selected'] = in_array($image['sha256'], $ids, true);
                unset($image);
                $meta['dashboard_selection_explicit'] = true;
            }
            if (array_key_exists('shopify_file_reference', $data)) {
                $found = false;
                foreach ($images as &$image) {
                    if (! empty($image['dashboard_selected']) && (!isset($data['reference_image_id']) || $image['sha256'] === $data['reference_image_id'])) {
                        $name = trim($data['shopify_file_reference'] ?? '');
                        if ($name !== '' && ! str_starts_with($name, 'gid://')) {
                            $url = $image['catalog_url'] ?? '';
                            $old = $product instanceof CatalogProductSheet && str_starts_with($url, '/storage/') ? substr($url, 9) : null;
                            $path = $old ? Storage::disk('public')->path($old) : Storage::disk('local')->path($image['path']);
                            $info = is_file($path) ? @getimagesize($path) : false;
                            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
                            if (! $ext) {
                                throw ValidationException::withMessages(['layout' => 'Formato della foto non supportato per il nome personalizzato.']);
                            }
                            $files = app(AutogenesiImageFilename::class);
                            $stem = $files->stem($name);
                            if ($stem === '') throw ValidationException::withMessages(['layout' => 'Inserisci un nome file valido.']);
                            $name = $stem.'.'.$ext;
                            if ($product instanceof CatalogProductSheet) {
                                $public = Storage::disk('public');
                                if ($old && ! $public->exists($old)) {
                                    throw ValidationException::withMessages(['layout' => 'Foto pubblica non disponibile.']);
                                }
                                $target = ($old ? dirname($old) : 'autogenesi/catalog/catalog-'.$current->id).'/'.$name;
                                if ($target !== $old) {
                                    if ($public->exists($target) && hash_file('sha256', $public->path($target)) !== hash_file('sha256', $path)) {
                                        throw ValidationException::withMessages(['layout' => 'Esiste già una foto diversa con questo nome.']);
                                    }
                                    if (! $public->exists($target)) {
                                        $stream = fopen($path, 'rb');
                                        try {
                                            $saved = $public->put($target, $stream);
                                        } finally {
                                            fclose($stream);
                                        }
                                        if (! $saved) throw ValidationException::withMessages(['layout' => 'Impossibile salvare la foto pubblica.']);
                                    }
                                    $image['catalog_url'] = '/storage/'.$target;
                                    $oldPath = $old;
                                }
                                $image['original_name'] = $name;
                                unset($image['shopify_url'], $image['public_url']);
                            } else {
                                $previous = $files->catalogPath($current->source_id, $image, $ext);
                                $target = $files->catalogPath($current->source_id, ['sha256' => $image['sha256'], 'original_name' => $name], $ext);
                                if (basename($target) !== $name) {
                                    throw ValidationException::withMessages(['layout' => 'Esiste già una foto diversa con questo nome.']);
                                }
                                $public = Storage::disk('public');
                                if (! $public->exists($target)) {
                                    $stream = fopen($path, 'rb');
                                    try {
                                        $saved = $public->put($target, $stream);
                                    } finally {
                                        fclose($stream);
                                    }
                                    if (! $saved) throw ValidationException::withMessages(['layout' => 'Impossibile salvare la foto pubblica.']);
                                }
                                if ($previous !== $target && $public->exists($previous) && empty($current->metadata['configurator_import'])) $oldPath = $previous;
                                $image['original_name'] = $name;
                                unset($image['shopify_url'], $image['public_url']);
                            }
                        }
                        $image['shopify_file_reference'] = $name;
                        $found = true;
                    }
                }
                unset($image);
                if (! $found) throw ValidationException::withMessages(['layout' => 'Seleziona prima la foto del cruscotto.']);
            }
            $current->update(['images' => $images, 'metadata' => $meta]);
        });
        if ($oldPath && ! collect($product->fresh()->images)->contains(fn ($image) => ($image['catalog_url'] ?? '') === '/storage/'.$oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }
    }
}
