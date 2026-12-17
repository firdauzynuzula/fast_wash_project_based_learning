<?php
/**
 * Fast Wash - Helper Meta WhatsApp Cloud API Resmi
 * Mengirim pesan nota pesanan secara background via Graph API (HTTPS / cURL).
 */

/**
 * Mengirim pesan WhatsApp melalui Meta WhatsApp Cloud API resmi.
 *
 * @param string $toPhone Nomor tujuan (format bebas, akan dinormalisasi ke 62...)
 * @param string $pesanText Isi pesan teks lengkap (dipakai jika WA_TEMPLATE_NAME kosong)
 * @param array<int, string> $templateParams Parameter body jika memakai template custom Meta
 * @return array{sent: bool, configured: bool, demo_mode: bool, message_id?: string, message: string}
 */
function kirim_whatsapp_cloud(string $toPhone, string $pesanText, array $templateParams = []): array
{
    $config        = require __DIR__ . '/config.php';
    $phoneNumberId = trim((string) ($config['wa_phone_number_id'] ?? ''));
    $accessToken   = trim((string) ($config['wa_access_token'] ?? ''));
    $templateName  = trim((string) ($config['wa_template_name'] ?? ''));
    $templateLang  = trim((string) ($config['wa_template_lang'] ?? 'id')) ?: 'id';
    $apiVersion    = trim((string) ($config['wa_api_version'] ?? 'v22.0')) ?: 'v22.0';

    if ($phoneNumberId === '' || $accessToken === '') {
        return [
            'sent'       => false,
            'configured' => false,
            'demo_mode'  => true,
            'message'    => 'WA_PHONE_NUMBER_ID / WA_ACCESS_TOKEN di .env belum diisi.',
        ];
    }

    $noWa = preg_replace('/\D/', '', $toPhone);
    if (str_starts_with($noWa, '0')) {
        $noWa = '62' . substr($noWa, 1);
    } elseif (str_starts_with($noWa, '8')) {
        $noWa = '628' . substr($noWa, 1);
    }

    if ($noWa === '') {
        return [
            'sent'       => false,
            'configured' => true,
            'demo_mode'  => false,
            'message'    => 'Nomor WhatsApp pelanggan kosong atau tidak valid.',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'sent'       => false,
            'configured' => true,
            'demo_mode'  => false,
            'message'    => 'Ekstensi PHP cURL tidak tersedia.',
        ];
    }

    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $noWa,
    ];

    if ($templateName !== '') {
        $langCode = ($templateName === 'hello_world' && $templateLang === 'id') ? 'en_US' : $templateLang;
        $tpl = [
            'name'     => $templateName,
            'language' => ['code' => $langCode],
        ];
        if ($templateName !== 'hello_world' && !empty($templateParams)) {
            $tpl['components'] = [[
                'type'       => 'body',
                'parameters' => array_map(
                    static fn($val) => ['type' => 'text', 'text' => (string) $val],
                    array_values($templateParams)
                ),
            ]];
        }
        $payload['type']     = 'template';
        $payload['template'] = $tpl;
    } else {
        $payload['type'] = 'text';
        $payload['text'] = [
            'preview_url' => true,
            'body'        => $pesanText,
        ];
    }

    $endpoint = "https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages";
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);

    $rawResponse = curl_exec($ch);
    $curlErr     = curl_error($ch);
    $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResponse === false) {
        return [
            'sent'       => false,
            'configured' => true,
            'demo_mode'  => false,
            'message'    => 'Gagal menghubungi Meta Cloud API: ' . $curlErr,
        ];
    }

    $decoded = json_decode((string) $rawResponse, true);
    if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded) && !empty($decoded['messages'][0]['id'])) {
        return [
            'sent'       => true,
            'configured' => true,
            'demo_mode'  => false,
            'message_id' => (string) $decoded['messages'][0]['id'],
            'message'    => 'Nota WhatsApp berhasil dikirim otomatis via Meta Cloud API.',
        ];
    }

    $errMsg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
    return [
        'sent'       => false,
        'configured' => true,
        'demo_mode'  => false,
        'message'    => 'Meta Cloud API menolak pengiriman: ' . $errMsg,
    ];
}
