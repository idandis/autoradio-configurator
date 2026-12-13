<?php

namespace App\Services;

use App\Models\AutogenesiProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class AutogenesiStandardAccessoriesImage
{
    public function generate(AutogenesiProduct $product): void
    {
        if (! \App\Models\CatalogProductSheet::canEdit($product) || ! config('services.openai.api_key')) {
            throw new RuntimeException('Creazione disponibile con chiave OpenAI configurata.');
        }
        $lock = Cache::lock('autogenesi-accessories-'.$product->id, 300);
        if (! $lock->get()) throw new RuntimeException('Creazione accessori già in corso.');

        try {
            app(ProductSheetProcessing::class)->check();
            $prompt = 'Photograph exactly ten separate Android car-radio installation accessories as a flat lay on pure white. Arrange them in an invisible grid with three equal columns and four equal rows: row 1 rear-camera RCA input cable, GPS antenna, RCA harness; row 2 RCA harness with 4G SIM slot, 4G LTE antenna, 4-pin USB cable; row 3 6-pin dual USB cables, external microphone, power wiring harness; row 4 radio antenna adapter in the center, other cells empty. Each object appears once, fully visible in the upper 65 percent of its cell, with a soft contact shadow. Leave the lower 35 percent of every cell empty white. This is a photograph of objects only, NOT a catalog, infographic, diagram, product card or labelled contact sheet. Absolutely no writing: no captions, labels, letters, numbers, logos, watermarks or package text. No radio, screen, dashboard, camera, CANBUS box, OBD adapter, DVR or 360 equipment. Illustrative set only; not a claim about a product package.';
            set_time_limit(300);
            $bytes = null;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $response = Http::withToken((string) config('services.openai.api_key'))->acceptJson()->timeout(210)
                    ->post('https://api.openai.com/v1/images/generations', [
                        'model' => config('services.openai.image_model', 'gpt-image-2.6-sunburst'),
                        'prompt' => $prompt, 'size' => '1024x1024', 'quality' => 'medium', 'output_format' => 'png', 'n' => 1,
                    ])->throw()->json();
                app(ProductSheetProcessing::class)->check();
                $encoded = data_get($response, 'data.0.b64_json');
                $candidate = is_string($encoded) ? base64_decode($encoded, true) : false;
                $info = $candidate ? @getimagesizefromstring($candidate) : false;
                if (! $info || ($info['mime'] ?? '') !== 'image/png' || $info[0] !== 1024 || $info[1] !== 1024 || strlen($candidate) > 8 * 1024 * 1024) {
                    throw new RuntimeException('Il servizio AI non ha restituito una foto quadrata valida.');
                }
                if (! $this->hasGeneratedText($candidate)) {
                    $bytes = $candidate;
                    break;
                }
            }
            if ($bytes === null) throw new RuntimeException('Non sono riuscito a generare gli accessori senza scritte. Riprova.');

            $path = 'autogenesi/products/'.$product->source_id.'/accessories-'.Str::uuid().'.png';
            $disk = Storage::disk('local');
            if (! $disk->put($path, $bytes)) throw new RuntimeException('Salvataggio foto accessori non riuscito.');
            try {
                DB::transaction(function () use ($product, $path, $bytes, $prompt) {
                    app(ProductSheetProcessing::class)->check();
                    $current = $product->locked();
                    $images = $current->images ?? [];
                    $images[] = ['path' => $path, 'sha256' => hash('sha256', $bytes), 'source_url' => null,
                        'width' => 1024, 'height' => 1024, 'role' => 'accessori', 'ai_generated' => true,
                        'illustrative' => true, 'ai_prompt' => $prompt, 'generated_at' => now()->toIso8601String()];
                    $current->update(['images' => $images]);
                });
            } catch (\Throwable $e) {
                $disk->delete($path);
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    private function hasGeneratedText(string $bytes): bool
    {
        $binary = collect(['/opt/homebrew/bin/tesseract', '/usr/local/bin/tesseract', '/usr/bin/tesseract'])
            ->first(fn ($path) => is_executable($path));
        if (! $binary) throw new RuntimeException('OCR locale non disponibile: installa Tesseract per verificare le etichette.');
        $process = new Process([$binary, 'stdin', 'stdout', '--psm', '11', '-l', 'eng']);
        $process->setInput($bytes);
        $process->setTimeout(20);
        $process->run();
        if (! $process->isSuccessful()) throw new RuntimeException('Verifica delle etichette non riuscita.');
        return (bool) preg_match('/[\pL]{3,}/u', $process->getOutput());
    }

}
