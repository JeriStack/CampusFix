<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class Badges
{
    public static function statusBadge(string $status): string
    {
        $map = [
            'Pending'     => ['bg-warning text-dark', 'fa-clock', 'Pending'],
            'In Progress' => ['bg-info text-dark', 'fa-wrench', 'In Progress'],
            'Completed'   => ['bg-success', 'fa-circle-check', 'Completed'],
        ];

        [$classes, $icon, $label] = $map[$status] ?? ['bg-secondary', 'fa-circle-question', $status];

        return self::render($classes, $icon, $label);
    }

    public static function priorityBadge(string $priority): string
    {
        $map = [
            'Low'    => ['bg-success', 'fa-arrow-down', 'Low'],
            'Medium' => ['bg-info text-dark', 'fa-minus', 'Medium'],
            'High'   => ['bg-warning text-dark', 'fa-arrow-up', 'High'],
            'Urgent' => ['bg-danger', 'fa-triangle-exclamation', 'Urgent'],
        ];

        [$classes, $icon, $label] = $map[$priority] ?? ['bg-secondary', 'fa-flag', $priority];

        return self::render($classes, $icon, $label);
    }

    public static function roleBadge(string $role): string
    {
        $map = [
            'admin'       => ['bg-danger', 'fa-shield-halved', 'Admin'],
            'maintenance' => ['bg-primary', 'fa-screwdriver-wrench', 'Maintenance'],
            'teacher'     => ['bg-info text-dark', 'fa-chalkboard-user', 'Teacher'],
            'staff'       => ['bg-secondary', 'fa-id-badge', 'Staff'],
            'student'     => ['bg-success', 'fa-graduation-cap', 'Student'],
        ];

        [$classes, $icon, $label] = $map[$role] ?? ['bg-secondary', 'fa-user', $role];

        return self::render($classes, $icon, $label);
    }

    public static function accountStatusBadge(string $status): string
    {
        $map = [
            'active'   => ['bg-success', 'fa-circle-check', 'Active'],
            'inactive' => ['bg-secondary', 'fa-circle-xmark', 'Inactive'],
        ];

        [$classes, $icon, $label] = $map[$status] ?? ['bg-secondary', 'fa-circle-question', $status];

        return self::render($classes, $icon, $label);
    }

    private static function render(string $classes, string $icon, string $label): string
    {
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return sprintf(
            '<span class="badge %s"><i class="fa-solid %s me-1" aria-hidden="true"></i>%s</span>',
            $classes,
            $icon,
            $safeLabel
        );
    }
}
