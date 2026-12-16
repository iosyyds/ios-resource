<?php
declare(strict_types=1);

namespace app\service;

/**
 * 轻量级 HMAC Token（无状态，适合 Swoole 常驻进程）
 * 格式：base64url(payload).base64url(hmac_sha256(payload, secret))
 */
class Token
{
    /** 有效期：7 天 */
    public const TTL = 7 * 86400;

    private static function secret(): string
    {
        $key = (string) env('APP_KEY', '');
        if ($key === '' || $key === 'please_change_me_to_a_random_string') {
            // 兜底密钥：部署脚本会生成随机 APP_KEY，正常不会走到这里
            $key = 'ios-resource-fallback-key:' . __FILE__;
        }
        return hash('sha256', $key, true);
    }

    public static function issue(int $adminId): string
    {
        $now     = time();
        $payload = self::b64encode((string) json_encode([
            'uid' => $adminId,
            'iat' => $now,
            'exp' => $now + self::TTL,
        ]));
        $signature = self::b64encode(hash_hmac('sha256', $payload, self::secret(), true));

        return $payload . '.' . $signature;
    }

    /**
     * @return array{uid:int,iat:int,exp:int}|null
     */
    public static function parse(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $signature] = $parts;
        if ($payload === '' || $signature === '') {
            return null;
        }

        $expected = self::b64encode(hash_hmac('sha256', $payload, self::secret(), true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $data = json_decode(self::b64decode($payload), true);
        if (!is_array($data) || empty($data['uid']) || empty($data['exp'])) {
            return null;
        }
        if ((int) $data['exp'] < time()) {
            return null;
        }

        return [
            'uid' => (int) $data['uid'],
            'iat' => (int) ($data['iat'] ?? 0),
            'exp' => (int) $data['exp'],
        ];
    }

    private static function b64encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64decode(string $data): string
    {
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
