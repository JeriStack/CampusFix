<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class AccountId
{
    public const DEFAULT_SUFFIX = 'MAN121';

    /** @var array<string, string> */
    private const ROLE_CODES = [
        'admin'       => '01',
        'maintenance' => '02',
        'staff'       => '03',
        'teacher'     => '04',
        'student'     => '05',
    ];

    /**
     * Format an institutional account identifier matching "C00-00-00000-MAN121".
     */
    public static function format(int $userId, string $role = '', ?string $createdAt = null): string
    {
        $year2 = self::resolveYear($createdAt);
        $roleCode = self::resolveRoleCode($role);
        $paddedId = str_pad((string) max(0, $userId), 5, '0', STR_PAD_LEFT);
        $suffix = self::resolveSuffix();

        return sprintf('C%s-%s-%s-%s', $year2, $roleCode, $paddedId, $suffix);
    }

    private static function resolveYear(?string $createdAt): string
    {
        if ($createdAt !== null) {
            $trimmed = trim($createdAt);
            if ($trimmed !== '') {
                $timestamp = strtotime($trimmed);
                if ($timestamp !== false) {
                    return date('y', $timestamp);
                }
            }
        }

        return date('y');
    }

    private static function resolveRoleCode(string $role): string
    {
        $normalized = strtolower(trim($role));

        return self::ROLE_CODES[$normalized] ?? '00';
    }

    private static function resolveSuffix(): string
    {
        $raw = getenv('CAMPUS_ID_SUFFIX');
        if ($raw === false && isset($_ENV['CAMPUS_ID_SUFFIX']) && is_string($_ENV['CAMPUS_ID_SUFFIX'])) {
            $raw = $_ENV['CAMPUS_ID_SUFFIX'];
        }

        if (is_string($raw)) {
            $candidate = strtoupper(trim($raw));
            if (preg_match('/^[A-Z]{3}\d{3}$/', $candidate) === 1) {
                return $candidate;
            }
        }

        return self::DEFAULT_SUFFIX;
    }
}
