<?php

namespace App\Services\Drive;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Carpeta de contenidos de Drive, leída con una cuenta de servicio a la que el titular
 * comparte solo esa carpeta. Los videos salen de «Por publicar» y terminan en «Publicados».
 */
class DriveFolder
{
    public const PENDING = 'Por publicar';

    public const PUBLISHED = 'Publicados';

    public const MAX_BYTES = 104857600;

    public const MAX_IMAGE_BYTES = 8388608;

    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function isConfigured(): bool
    {
        return filled(config('services.drive.folder_id')) && is_file((string) config('services.drive.key_file'));
    }

    /** Correo de la cuenta de servicio: es con quien se comparte la carpeta. */
    public function robotEmail(): ?string
    {
        $file = (string) config('services.drive.key_file');

        return is_file($file) ? (json_decode((string) file_get_contents($file), true)['client_email'] ?? null) : null;
    }

    /** @return list<array{id: string, name: string, size_mb: float, modified_at: string, too_large: bool}> */
    public function pendingVideos(): array
    {
        return $this->pending("mimeType = 'video/mp4'", self::MAX_BYTES);
    }

    /** @return list<array{id: string, name: string, size_mb: float, modified_at: string, too_large: bool}> */
    public function pendingImages(): array
    {
        return $this->pending("(mimeType = 'image/jpeg' or mimeType = 'image/png' or mimeType = 'image/webp')", self::MAX_IMAGE_BYTES);
    }

    /**
     * Copia al servidor las imágenes de «Por publicar», en el orden dado, y devuelve sus rutas en el disco público.
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public function downloadImages(array $fileIds): array
    {
        $available = collect($this->pendingImages())->keyBy('id');
        $disk = Storage::disk('public');
        $disk->makeDirectory('publications/slides');
        $paths = [];

        try {
            foreach ($fileIds as $fileId) {
                $file = $available->get($fileId) ?? throw new RuntimeException('Una imagen no está en la carpeta «'.self::PENDING.'».');

                if ($file['too_large']) {
                    throw new RuntimeException('«'.$file['name'].'» pesa '.$file['size_mb'].' MB y el límite es 8 MB.');
                }

                $path = 'publications/slides/'.Str::random(40).'.'.strtolower(pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg');
                $response = $this->client()->timeout(120)->sink($disk->path($path))->get(self::API.'/'.$fileId, ['alt' => 'media']);
                $paths[] = $path;

                if ($response->failed()) {
                    throw new RuntimeException('Drive no entregó «'.$file['name'].'». Inténtalo de nuevo.');
                }
            }
        } catch (RuntimeException $exception) {
            $disk->delete($paths);

            throw $exception;
        }

        return $paths;
    }

    /** @return list<array{id: string, name: string, size_mb: float, modified_at: string, too_large: bool}> */
    private function pending(string $mimeQuery, int $limit): array
    {
        $files = $this->search(sprintf("'%s' in parents and %s and trashed = false", $this->subfolderId(self::PENDING), $mimeQuery));

        return array_map(fn (array $file): array => [
            'id' => $file['id'],
            'name' => $file['name'],
            'size_mb' => round((int) ($file['size'] ?? 0) / 1048576, 1),
            'modified_at' => $file['modifiedTime'] ?? '',
            'too_large' => (int) ($file['size'] ?? 0) > $limit,
        ], $files);
    }

    /** Copia al servidor un video de «Por publicar» y devuelve su ruta en el disco público. */
    public function download(string $fileId): string
    {
        $file = collect($this->pendingVideos())->firstWhere('id', $fileId);

        if (! $file) {
            throw new RuntimeException('Ese video no está en la carpeta «'.self::PENDING.'».');
        }

        if ($file['too_large']) {
            throw new RuntimeException('«'.$file['name'].'» pesa '.$file['size_mb'].' MB y el límite es 100 MB.');
        }

        $disk = Storage::disk('public');
        $disk->makeDirectory('publications/media');
        $path = 'publications/media/'.Str::random(40).'.mp4';
        $response = $this->client()->timeout(300)->sink($disk->path($path))->get(self::API.'/'.$fileId, ['alt' => 'media']);

        if ($response->failed()) {
            $disk->delete($path);

            throw new RuntimeException('Drive no entregó el video. Inténtalo de nuevo.');
        }

        return $path;
    }

    public function markPublished(string $fileId): void
    {
        $query = http_build_query([
            'addParents' => $this->subfolderId(self::PUBLISHED),
            'removeParents' => $this->subfolderId(self::PENDING),
        ]);

        $this->client()->patch(self::API.'/'.$fileId.'?'.$query, (object) [])->throw();
    }

    private function subfolderId(string $name): string
    {
        $folders = $this->search(sprintf(
            "'%s' in parents and name = '%s' and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
            config('services.drive.folder_id'),
            $name,
        ));

        return $folders[0]['id'] ?? throw new RuntimeException('No encuentro la carpeta «'.$name.'». Créala dentro de la carpeta compartida.');
    }

    /** @return list<array<string, mixed>> */
    private function search(string $query): array
    {
        $response = $this->client()->get(self::API, ['q' => $query, 'fields' => 'files(id,name,size,modifiedTime)', 'orderBy' => 'name', 'pageSize' => 100]);

        if ($response->failed()) {
            throw new RuntimeException('Drive no respondió. Revisa que la carpeta esté compartida con la cuenta robot.');
        }

        return $response->json('files', []);
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(30);
    }

    private function token(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google Drive no está configurado en el administrador.');
        }

        return Cache::remember('drive-access-token', now()->addMinutes(50), function (): string {
            $key = json_decode((string) file_get_contents((string) config('services.drive.key_file')), true);
            $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
            $body = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
                'iss' => $key['client_email'] ?? '',
                'scope' => 'https://www.googleapis.com/auth/drive',
                'aud' => self::TOKEN_URL,
                'iat' => time(),
                'exp' => time() + 3600,
            ]));

            if (! openssl_sign($body, $signature, $key['private_key'] ?? '', OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('La clave de la cuenta robot no es válida.');
            }

            $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $body.'.'.$encode($signature),
            ]);

            return $response->json('access_token') ?? throw new RuntimeException('Google rechazó la clave de la cuenta robot.');
        });
    }
}
