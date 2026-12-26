<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class Pagination
{
    /**
     * Calculate normalized pagination bounds and SQL offset.
     *
     * @return array{page: int, per_page: int, total_items: int, total_pages: int, offset: int}
     */
    public static function calculate(int $totalItems, int $requestedPage, int $perPage = 10): array
    {
        $normalizedTotal = max(0, $totalItems);
        $normalizedPerPage = max(1, $perPage);
        $totalPages = max(1, (int) ceil($normalizedTotal / $normalizedPerPage));
        $page = max(1, min($requestedPage, $totalPages));
        $offset = ($page - 1) * $normalizedPerPage;

        return [
            'page'        => $page,
            'per_page'    => $normalizedPerPage,
            'total_items' => $normalizedTotal,
            'total_pages' => $totalPages,
            'offset'      => $offset,
        ];
    }

    /**
     * Build a query string preserving active filters while updating the page number.
     *
     * @param array<string, mixed> $params
     */
    public static function queryString(array $params, int $page): string
    {
        $filtered = [];

        foreach ($params as $key => $value) {
            if ($key === 'page' || $value === null || $value === '') {
                continue;
            }
            if (is_scalar($value)) {
                $stringValue = (string) $value;
                if ($stringValue !== '') {
                    $filtered[$key] = $stringValue;
                }
            }
        }

        $filtered['page'] = max(1, $page);

        return http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);
    }
}
