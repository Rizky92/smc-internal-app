<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SatuSehatService
{
    public const NIK_IDENTIFIER_SYSTEM = 'https://fhir.kemkes.go.id/id/nik';

    protected string $client;

    protected ?string $secret;

    protected string $environment;

    protected string $baseUrl;

    protected string $oauthBaseUrl;

    protected string $fhirBaseUrl;

    protected int $timeout;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(array $config = [])
    {
        $this->client = (string) ($config['client'] ?? config('satusehat.client'));
        $this->secret = $config['secret'] ?? config('satusehat.secret');
        $this->timeout = (int) ($config['timeout'] ?? config('satusehat.timeout', 20));

        $baseUrls = config('satusehat.base_urls', []);
        $environment = (string) ($config['environment'] ?? config('satusehat.environment', 'development'));

        // Environment yang tidak dikenal selalu memakai development supaya
        // kesalahan konfigurasi tidak mengarah ke production.
        if (! is_array($baseUrls) || ! array_key_exists($environment, $baseUrls)) {
            $environment = 'development';
        }

        $this->environment = $environment;

        $baseUrl = $config['base_url']
            ?? ($baseUrls[$environment] ?? config('satusehat.base_url'));

        if (empty($baseUrl)) {
            throw new RuntimeException('Base URL Satu Sehat belum dikonfigurasi.');
        }

        $this->baseUrl = rtrim((string) $baseUrl, '/');
        $this->oauthBaseUrl = $this->baseUrl.'/oauth2/v1';
        $this->fhirBaseUrl = $this->baseUrl.'/fhir-r4/v1';
    }

    public function environment(): string
    {
        return $this->environment;
    }

    /**
     * Mengambil token OAuth dari cache atau meminta token baru bila belum ada
     * atau sudah mendekati kedaluwarsa.
     */
    public function getAccessToken(bool $refresh = false): string
    {
        $cacheKey = 'satusehat:access_token:'.$this->environment;

        if (! $refresh && ($token = Cache::get($cacheKey))) {
            return (string) $token;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->timeout($this->timeout)
            ->post($this->oauthBaseUrl.'/accesstoken?grant_type=client_credentials', [
                'client_id'     => $this->client,
                'client_secret' => $this->secret,
            ]);

        $response->throw();

        $data = (array) $response->json();
        $token = $data['access_token'] ?? null;

        if (empty($token)) {
            throw new RuntimeException('Satu Sehat tidak mengembalikan access token.');
        }

        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $ttl = max(60, $expiresIn - 60);

        Cache::put($cacheKey, $token, $ttl);

        return (string) $token;
    }

    /**
     * Membuat resource Patient dan mengembalikan body respons (201 berisi id).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createPatient(array $payload): array
    {
        $response = Http::withToken($this->getAccessToken())
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->post($this->fhirBaseUrl.'/Patient', $payload);

        $response->throw();

        return (array) $response->json();
    }

    /**
     * Mencari Patient berdasarkan NIK. `total` lebih dari nol berarti MPI sudah
     * ada; `ihs_number` diambil dari entri pertama.
     *
     * @return array{total: int, ihs_number: string|null, resource: array<string, mixed>|null}
     */
    public function findPatientByNik(string $nik): array
    {
        $response = Http::withToken($this->getAccessToken())
            ->acceptJson()
            ->timeout($this->timeout)
            ->get($this->fhirBaseUrl.'/Patient', [
                'identifier' => self::NIK_IDENTIFIER_SYSTEM.'|'.trim($nik),
            ]);

        $response->throw();

        $data = (array) $response->json();
        $entry = $data['entry'][0]['resource'] ?? null;
        $total = (int) ($data['total'] ?? (empty($data['entry']) ? 0 : count($data['entry'])));

        return [
            'total'      => $total,
            'ihs_number' => $entry['id'] ?? null,
            'resource'   => is_array($entry) ? $entry : null,
        ];
    }
}
