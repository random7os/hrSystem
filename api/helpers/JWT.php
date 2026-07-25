<?php
/**
 * JWT Helper for Authentication
 * Simple JWT implementation without external dependencies
 */

class JWT {
    private static $secret = 'hr_system_secret_key_2024_very_secure';
    private static $algo = 'HS256';

    public static function encode($payload) {
        $header = self::base64UrlEncode(json_encode([
            'typ' => 'JWT',
            'alg' => self::$algo
        ]));

        $payload['iat'] = time();
        $payload['exp'] = time() + (8 * 3600); // 8 hours

        $payloadEncoded = self::base64UrlEncode(json_encode($payload));
        $signature = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payloadEncoded", self::$secret, true)
        );

        return "$header.$payloadEncoded.$signature";
    }

    public static function decode($token) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;

        $expectedSignature = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payload", self::$secret, true)
        );

        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $payloadData = json_decode(self::base64UrlDecode($payload), true);

        if (!$payloadData || !isset($payloadData['exp']) || $payloadData['exp'] < time()) {
            return null;
        }

        return $payloadData;
    }

    private static function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode($data) {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
