<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Notificações push da web sem dependências nem serviços pagos.
 * Cifra a mensagem para o aparelho (RFC 8291, aes128gcm) e assina o pedido com a chave do site (VAPID, RFC 8292).
 * O serviço de push do navegador (Google, Apple, Mozilla, Microsoft) só transporta conteúdo cifrado.
 */
final class WebPush
{
    /** Únicos servidores para onde o site aceita enviar: impede usar o endereço para atacar outros sistemas. */
    private const HOSTS = [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        '.push.services.mozilla.com',
        '.push.apple.com',
        '.notify.windows.com',
    ];

    private const CURVE_OID = '06082a8648ce3d030107'; // prime256v1 (P-256)

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $s): ?string
    {
        if ($s === '' || !preg_match('~^[A-Za-z0-9_\-+/]+={0,2}$~', $s)) {
            return null;
        }
        $raw = base64_decode(strtr(rtrim($s, '='), '-_', '+/'), true);
        return $raw === false ? null : $raw;
    }

    /**
     * Valida a subscrição enviada pelo navegador (PushSubscription.toJSON()).
     *
     * @return array{endpoint:string, p256dh:string, auth:string}|null
     */
    public static function parseSubscription(mixed $in): ?array
    {
        if (!is_array($in) || !is_string($in['endpoint'] ?? null) || !is_array($in['keys'] ?? null)) {
            return null;
        }
        $p256dh = is_string($in['keys']['p256dh'] ?? null) ? self::unb64($in['keys']['p256dh']) : null;
        $auth = is_string($in['keys']['auth'] ?? null) ? self::unb64($in['keys']['auth']) : null;
        if (!self::isPushEndpoint($in['endpoint'])
            || $p256dh === null || strlen($p256dh) !== 65 || $p256dh[0] !== "\x04"
            || $auth === null || strlen($auth) !== 16
            || openssl_pkey_get_public(self::publicPem($p256dh)) === false) {
            self::clearOpensslErrors();
            return null;
        }
        return ['endpoint' => $in['endpoint'], 'p256dh' => self::b64($p256dh), 'auth' => self::b64($auth)];
    }

    public static function isPushEndpoint(string $url): bool
    {
        if (strlen($url) > 1000 || !preg_match('~^https://([a-z0-9.\-]+)/[\x21-\x7e]+$~i', $url, $m)) {
            return false;
        }
        $host = strtolower($m[1]);
        foreach (self::HOSTS as $h) {
            if ($h[0] === '.' ? str_ends_with($host, $h) : $host === $h) {
                return true;
            }
        }
        return false;
    }

    /** @return array{public:string, private:string} par de chaves em base64url (ponto de 65 bytes e escalar de 32) */
    public static function newKeys(): array
    {
        $key = openssl_pkey_new([
            'config' => APP_ROOT . '/app/pwa/openssl.cnf',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        $ec = $key === false ? null : (openssl_pkey_get_details($key)['ec'] ?? null);
        if ($ec === null) {
            throw new \RuntimeException('O OpenSSL não conseguiu criar chaves P-256: ' . (string) openssl_error_string());
        }
        $pad = static fn (string $v) => str_pad($v, 32, "\0", STR_PAD_LEFT);
        return ['public' => self::b64("\x04" . $pad($ec['x']) . $pad($ec['y'])), 'private' => self::b64($pad($ec['d']))];
    }

    /**
     * Cifra o conteúdo para um aparelho. $salt e $local só são indicados nos testes (vetor da RFC 8291).
     *
     * @param array{public:string, private:string}|null $local
     */
    public static function encrypt(string $payload, string $p256dh, string $auth, ?string $salt = null, ?array $local = null): string
    {
        $uaPublic = (string) self::unb64($p256dh);
        $local ??= self::newKeys();
        $asPublic = (string) self::unb64($local['public']);
        $salt ??= random_bytes(16);

        $peer = openssl_pkey_get_public(self::publicPem($uaPublic));
        $mine = openssl_pkey_get_private(self::privatePem($local));
        $secret = $peer && $mine ? openssl_pkey_derive($peer, $mine, 32) : false;
        if ($secret === false) {
            throw new \RuntimeException('Não foi possível cifrar a notificação.');
        }
        $hmac = static fn (string $key, string $data) => hash_hmac('sha256', $data, $key, true);
        $ikm = $hmac($hmac((string) self::unb64($auth), $secret), "WebPush: info\0" . $uaPublic . $asPublic . "\x01");
        $prk = $hmac($salt, $ikm);
        $cek = substr($hmac($prk, "Content-Encoding: aes128gcm\0\x01"), 0, 16);
        $nonce = substr($hmac($prk, "Content-Encoding: nonce\0\x01"), 0, 12);
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Não foi possível cifrar a notificação.');
        }
        return $salt . pack('N', 4096) . chr(strlen($asPublic)) . $asPublic . $cipher . $tag;
    }

    /**
     * Cabeçalho Authorization (VAPID) para o servidor de push do endereço indicado.
     *
     * @param array{public:string, private:string} $keys
     */
    public static function vapid(string $endpoint, array $keys, string $subject, int $now): string
    {
        $json = static fn (array $v) => self::b64((string) json_encode($v, JSON_UNESCAPED_SLASHES));
        $data = $json(['typ' => 'JWT', 'alg' => 'ES256']) . '.' . $json([
            'aud' => 'https://' . parse_url($endpoint, PHP_URL_HOST),
            'exp' => $now + 12 * 3600,
            'sub' => $subject,
        ]);
        $key = openssl_pkey_get_private(self::privatePem($keys));
        $der = '';
        if ($key === false || !openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Não foi possível assinar a notificação.');
        }
        return 'vapid t=' . $data . '.' . self::b64(self::derToRaw($der)) . ', k=' . $keys['public'];
    }

    /**
     * Envia em paralelo. Devolve o código HTTP de cada pedido (0 = sem resposta).
     *
     * @param array<int, array{endpoint:string, headers:list<string>, body:string}> $requests
     * @return array<int,int>
     */
    public static function post(array $requests): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($requests as $i => $r) {
            $ch = curl_init($r['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $r['body'],
                CURLOPT_HTTPHEADER => $r['headers'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$i] = $ch;
        }
        do {
            $state = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $state === CURLM_OK);
        $codes = [];
        foreach ($handles as $i => $ch) {
            $codes[$i] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $ch);
        }
        curl_multi_close($multi);
        return $codes;
    }

    private static function publicPem(string $point): string
    {
        $der = hex2bin('3059301306072a8648ce3d0201' . self::CURVE_OID . '034200') . $point;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** @param array{public:string, private:string} $keys */
    private static function privatePem(array $keys): string
    {
        $der = hex2bin('30770201010420') . self::unb64($keys['private'])
            . hex2bin('a00a' . self::CURVE_OID . 'a144034200') . self::unb64($keys['public']);
        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    /** Assinatura ECDSA: de DER (OpenSSL) para r||s com 64 bytes (JWT). */
    private static function derToRaw(string $der): string
    {
        $out = '';
        $pos = 2;
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $out .= str_pad(ltrim(substr($der, $pos + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }

    private static function clearOpensslErrors(): void
    {
        while (openssl_error_string() !== false) {
            // esvazia a fila de erros do OpenSSL
        }
    }
}
