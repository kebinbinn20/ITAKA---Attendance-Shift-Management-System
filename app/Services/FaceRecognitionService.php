<?php

namespace App\Services;

use App\Support\FaceMatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FaceRecognitionService
{
    public function descriptor(string $image): array
    {
        $url = rtrim((string) config('face.service_url'), '/');
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $token = config('face.service_token');

        if (! in_array($host, ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
            || $scheme !== 'http'
            || ! is_string($token)
            || $token === '') {
            throw ValidationException::withMessages([
                'face_image' => 'Layanan verifikasi wajah lokal belum dikonfigurasi.',
            ]);
        }

        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->post($url.'/descriptor', ['image' => $image]);
        } catch (ConnectionException $exception) {
            throw ValidationException::withMessages([
                'face_image' => 'Layanan verifikasi wajah lokal tidak tersedia. Minta HR menghubungi administrator.',
            ]);
        }

        if ($response->status() === 422) {
            throw ValidationException::withMessages([
                'face_image' => $response->json('error', 'Wajah tidak dapat dikenali. Ambil ulang foto dengan wajah terlihat jelas.'),
            ]);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'face_image' => 'Layanan verifikasi wajah gagal memproses foto. Minta HR menghubungi administrator.',
            ]);
        }

        $descriptor = $response->json('descriptor');
        if (! is_array($descriptor) || count($descriptor) !== FaceMatcher::EMBEDDING_LENGTH) {
            throw ValidationException::withMessages([
                'face_image' => 'Layanan verifikasi wajah mengembalikan data yang tidak valid.',
            ]);
        }

        foreach ($descriptor as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                throw ValidationException::withMessages([
                    'face_image' => 'Layanan verifikasi wajah mengembalikan data yang tidak valid.',
                ]);
            }
        }

        return array_map('floatval', $descriptor);
    }
}
