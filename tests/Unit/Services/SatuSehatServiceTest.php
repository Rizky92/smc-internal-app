<?php

namespace Tests\Unit\Services;

use App\Services\SatuSehatService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SatuSehatServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'satusehat.client'      => 'client-uji',
            'satusehat.secret'      => 'secret-uji',
            'satusehat.environment' => 'development',
            'satusehat.timeout'     => 20,
            'cache.default'         => 'array',
        ]);

        Cache::flush();
    }

    public function test_membuat_patient_mengirim_payload_dengan_token_bearer(): void
    {
        $this->fakeSatuSehat([
            '*/Patient' => Http::response(['resourceType' => 'Patient', 'id' => 'IHS-123'], 201),
        ]);

        $hasil = (new SatuSehatService)->createPatient([
            'resourceType' => 'Patient',
            'name'         => [['use' => 'official', 'text' => 'Pasien Uji']],
        ]);

        $this->assertSame('IHS-123', $hasil['id']);

        Http::assertSent(function (Request $request): bool {
            if (str_contains($request->url(), '/accesstoken')) {
                return $request->method() === 'POST'
                    && $request['client_id'] === 'client-uji'
                    && $request['client_secret'] === 'secret-uji';
            }

            return $request->url() === 'https://api-satusehat-dev.dto.kemkes.go.id/fhir-r4/v1/Patient'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer token-uji')
                && $request['resourceType'] === 'Patient';
        });
    }

    public function test_token_oauth_dipakai_ulang_dari_cache(): void
    {
        $this->fakeSatuSehat([
            '*/Patient' => Http::response(['resourceType' => 'Patient', 'id' => 'IHS-123'], 201),
        ]);

        $service = new SatuSehatService;
        $service->createPatient(['resourceType' => 'Patient']);
        $service->createPatient(['resourceType' => 'Patient']);

        $permintaanToken = collect(Http::recorded())
            ->filter(fn (array $pasangan): bool => str_contains($pasangan[0]->url(), '/accesstoken'));

        $this->assertCount(1, $permintaanToken);
        Http::assertSentCount(3);
    }

    public function test_mencari_patient_berdasarkan_nik(): void
    {
        $this->fakeSatuSehat([
            '*/Patient?*' => Http::response([
                'resourceType' => 'Bundle',
                'total'        => 1,
                'entry'        => [
                    ['resource' => ['resourceType' => 'Patient', 'id' => 'IHS-999']],
                ],
            ]),
        ]);

        $hasil = (new SatuSehatService)->findPatientByNik('1234567890123456');

        $this->assertSame(1, $hasil['total']);
        $this->assertSame('IHS-999', $hasil['ihs_number']);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_contains(urldecode($request->url()), 'identifier=https://fhir.kemkes.go.id/id/nik|1234567890123456')
            && $request->hasHeader('Authorization', 'Bearer token-uji'));
    }

    public function test_lingkungan_production_memakai_base_url_production(): void
    {
        config(['satusehat.environment' => 'production']);

        $this->fakeSatuSehat([]);

        (new SatuSehatService)->getAccessToken();

        Http::assertSent(fn (Request $request): bool => str_starts_with(
            $request->url(),
            'https://api-satusehat.kemkes.go.id/oauth2/v1/accesstoken'
        ));
    }

    /**
     * @param  array<string, PromiseInterface|Response>  $fake
     */
    private function fakeSatuSehat(array $fake): void
    {
        Http::fake($fake + [
            '*/accesstoken*' => Http::response([
                'access_token' => 'token-uji',
                'expires_in'   => 3600,
            ]),
        ]);
    }
}
