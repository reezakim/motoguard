<?php

declare(strict_types=1);

namespace MotoGuard\Http;

use MotoGuard\App;
use MotoGuard\Support\Env;

/** Render halaman dengan layout aplikasi (top bar, navigasi, ringkasan armada dari DB). */
final class Page
{
    /** key => [href, ikon, label] */
    public const NAV = [
        'peta' => ['/', 'map', 'Peta Live'],
        'insiden' => ['/insiden', 'alert-triangle', 'Insiden'],
        'armada' => ['/armada', 'motorbike', 'Armada'],
        'penyewa' => ['/penyewa', 'users', 'Penyewa'],
        'sewa' => ['/sewa', 'receipt', 'Sewa'],
        'ketersediaan' => ['/ketersediaan', 'calendar', 'Ketersediaan'],
        'rekap' => ['/rekap', 'chart-bar', 'Rekap'],
        'demo' => ['/demo', 'player-play', 'Demo'],
        'tentang' => ['/tentang', 'info-circle', 'Tentang'],
    ];

    public const PROBLEM_STATES = ['luar_zona', 'ngebut', 'sinyal_hilang', 'mesin_mati_paksa', 'telat'];

    public function __construct(private App $app) {}

    /** @param array<string, mixed> $vars */
    public function render(Request $req, string $template, string $title, string $active, array $vars = [], int $status = 200): Response
    {
        $db = $this->app->db();
        $counts = $db->query(
            "SELECT
               SUM(u.status = 'tersedia') AS tersedia,
               SUM(u.status = 'disewa') AS disewa,
               SUM(l.live_state IN ('" . implode("','", self::PROBLEM_STATES) . "')) AS bermasalah
             FROM units u LEFT JOIN unit_live l ON l.unit_id = u.id WHERE u.status <> 'nonaktif'",
        )->fetch() ?: [];
        $alerts = $db->query(
            "SELECT COUNT(*) AS open_n, SUM(severity = 'kritis') AS kritis FROM alerts WHERE ack_at IS NULL",
        )->fetch() ?: [];
        $nav = self::NAV;
        if (!self::demoMode()) {
            unset($nav['demo']);
        }

        $html = $this->app->view()->render($template, $vars + [
            'title' => $title,
            'active' => $active,
            'nav' => $nav,
            'user' => $req->attrs['user'] ?? null,
            'csrf' => $this->app->csrf()->token(),
            'summary' => [
                'tersedia' => (int) ($counts['tersedia'] ?? 0),
                'disewa' => (int) ($counts['disewa'] ?? 0),
                'bermasalah' => (int) ($counts['bermasalah'] ?? 0),
            ],
            'openAlerts' => (int) ($alerts['open_n'] ?? 0),
            'openCritical' => (int) ($alerts['kritis'] ?? 0),
            'present' => ($req->query['present'] ?? '') === '1',
            'demoMode' => self::demoMode(),
        ]);

        return Response::html($html, $status);
    }

    public static function demoMode(): bool
    {
        return Env::bool('DEMO_MODE');
    }
}
