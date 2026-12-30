<?php

namespace PayHook\Laravel\Data;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\PlainTextRenderer;
use BaconQrCode\Renderer\RendererInterface;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use SensitiveParameter;

/**
 * Kode penghubung "PayHook Connect": dipindai atau ditempel di aplikasi PayHook v1.12+
 * sehingga URL, token, dan secret tidak perlu diketik.
 *
 * Kode ini berisi token dan secret. Tampilkan hanya kepada pemilik akun, jangan dicatat
 * di log, dan jangan dibuat lewat layanan QR pihak ketiga.
 */
final class ConnectCode implements JsonSerializable
{
    public const VERSION = 1;

    private const AUTH_TYPES = ['bearer', 'api_key', 'basic', 'none'];

    /**
     * @param string      $name            nama yang tampil di aplikasi (mis. nama toko)
     * @param string|null $token           untuk auth "basic": "username:password"
     * @param string|null $heartbeatToken  kosong = memakai token webhook (hanya bila auth "bearer")
     * @param string|null $heartbeatSecret kosong = memakai secret webhook
     */
    public function __construct(
        public readonly string $name,
        public readonly string $webhookUrl,
        #[SensitiveParameter] private readonly ?string $token = null,
        #[SensitiveParameter] private readonly ?string $secret = null,
        public readonly ?string $heartbeatUrl = null,
        #[SensitiveParameter] private readonly ?string $heartbeatToken = null,
        #[SensitiveParameter] private readonly ?string $heartbeatSecret = null,
        public readonly string $auth = 'bearer',
        public readonly string $apiKeyHeader = 'X-API-Key',
    ) {
        foreach (array_filter([$webhookUrl, $heartbeatUrl]) as $url) {
            if (! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException("PayHook hanya menerima URL https:// (periksa APP_URL atau TrustProxies), diberikan: {$url}");
            }
        }
        if (! in_array($auth, self::AUTH_TYPES, true)) {
            throw new InvalidArgumentException("Jenis auth PayHook tidak dikenal: {$auth}");
        }
        if ($auth !== 'none' && (string) $token === '') {
            throw new InvalidArgumentException('Token PayHook belum diisi.');
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        $filled = static fn (?string $v): bool => $v !== null && $v !== '';

        $code = [
            'payhook_connect' => self::VERSION,
            'name' => $this->name,
            'webhook' => array_filter([
                'url' => $this->webhookUrl,
                'auth' => $this->auth,
                'token' => $this->auth === 'none' ? null : $this->token,
                'header' => $this->auth === 'api_key' ? $this->apiKeyHeader : null,
                'secret' => $this->secret,
            ], $filled),
        ];
        if ($filled($this->heartbeatUrl)) {
            $code['heartbeat'] = array_filter([
                'url' => $this->heartbeatUrl,
                'token' => $this->heartbeatToken,
                'secret' => $this->heartbeatSecret,
            ], $filled);
        }

        return $code;
    }

    /** Teks yang ditempel di aplikasi, sama dengan isi QR. */
    public function toJson(): string
    {
        return json_encode($this, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** QR sebagai SVG. Membutuhkan bacon/bacon-qr-code. */
    public function toSvg(int $size = 280): string
    {
        self::requireQrLibrary();

        return $this->draw(new ImageRenderer(new RendererStyle($size), new SvgImageBackEnd()));
    }

    /** QR sebagai teks untuk terminal. Membutuhkan bacon/bacon-qr-code. */
    public function toTerminal(): string
    {
        self::requireQrLibrary();

        return $this->draw(new PlainTextRenderer());
    }

    private function draw(RendererInterface $renderer): string
    {
        return (new Writer($renderer))->writeString($this->toJson(), 'UTF-8');
    }

    private static function requireQrLibrary(): void
    {
        if (! class_exists(Writer::class)) {
            throw new LogicException('Untuk membuat QR, jalankan: composer require bacon/bacon-qr-code');
        }
    }
}
