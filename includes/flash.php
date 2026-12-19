<?php
/**
 * Flash messaging helper.
 */

declare(strict_types=1);

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['_flashes']) || !is_array($_SESSION['_flashes'])) {
        $_SESSION['_flashes'] = [];
    }
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function flash_pull_all(): array
{
    $items = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($items) ? $items : [];
}
