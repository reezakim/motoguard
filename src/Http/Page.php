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
        'dashboard' => ['/', 'shield-check', 'Dashboard'],
        'lokasi' => ['/lokasi', 'map-pin', 'Lokasi Penyewa'],
        'penyewa' => ['/penyewa', 'users', 'Penyewa'],
        'armada' => ['/armada', 'motorbike', 'Armada'],
        'sewa' => ['/sewa', 'receipt', 'Sewa'],
        'ketersediaan' => ['/ketersediaan', 'calendar', 'Ketersediaan'],
        'insiden' => ['/insiden', 'alert-triangle', 'Insiden'],
        'demo' => ['/demo', 'player-play', 'Demo'],
        'tentang' => ['/tentang', 'info-circle', 'Tentang'],
    ];

    public const CUSTOMER_NAV = [
        'ringkasan' => ['/customer', 'shield-check', 'Ringkasan'],
        'profil' => ['/customer/profil', 'users', 'Profil & Lokasi'],
        'katalog' => ['/customer/katalog', 'motorbike', 'Katalog Motor'],
        'riwayat' => ['/customer/riwayat', 'receipt', 'Riwayat Sewa'],
    ];

    public const PROBLEM_STATES = ['luar_zona', 'ngebut', 'sinyal_hilang', 'mesin_mati_paksa', 'telat'];

    public function __construct(private App $app) {}

    /** @param array<string, mixed> $vars */
    public function renderCustomer(Request $req, string $template, string $title, string $active, array $vars = [], int $status = 200): Response
    {
        $html = $this->app->view()->render($template, $vars + [
            'title' => $title,
            'active' => $active,
            'nav' => self::CUSTOMER_NAV,
            'user' => $req->attrs['user'] ?? null,
            'csrf' => $this->app->csrf()->token(),
        ], 'layout_customer');

        return Response::html($html, $status);
    }

    /** @param array<string, mixed> $vars */
    public function render(Request $req, string $template, string $title, string $active, array $vars = [], int $status = 200): Response
    {
        $db = $this->app->db();
        $nowStr = $this->app->clock()->now()->format('Y-m-d H:i:s.v');
        $counts = $db->query(
            "SELECT
               SUM(u.status = 'tersedia') AS tersedia,
               SUM(u.status = 'disewa') AS disewa
             FROM units u WHERE u.status <> 'nonaktif'",
        )->fetch() ?: [];
        $lateSt = $db->prepare("SELECT COUNT(*) FROM rentals WHERE status = 'aktif' AND end_at < ?");
        $lateSt->execute([$nowStr]);
        $lateCount = (int) $lateSt->fetchColumn();
        $alerts = $db->query(
            "SELECT COUNT(*) AS open_n, SUM(severity = 'kritis') AS kritis FROM alerts WHERE ack_at IS NULL",
        )->fetch() ?: [];
        $nav = self::NAV;
        if (App::isProd() || !self::demoMode()) {
            unset($nav['demo']);
        }
        $user = $req->attrs['user'] ?? null;
        if (!is_array($user) || !\MotoGuard\Auth\Auth::hasPermission($user, 'view_precise_location')) {
            unset($nav['lokasi']);
        }

        $html = $this->app->view()->render($template, $vars + [
            'title' => $title,
            'active' => $active,
            'nav' => $nav,
            'user' => $user,
            'csrf' => $this->app->csrf()->token(),
            'summary' => [
                'tersedia' => (int) ($counts['tersedia'] ?? 0),
                'disewa' => (int) ($counts['disewa'] ?? 0),
                'bermasalah' => $lateCount,
            ],
            'openAlerts' => (int) ($alerts['open_n'] ?? 0),
            'openCritical' => (int) ($alerts['kritis'] ?? 0),
            'present' => ($req->query['present'] ?? '') === '1',
            'demoMode' => !App::isProd() && self::demoMode(),
        ]);

        return Response::html($html, $status);
    }

    public static function demoMode(): bool
    {
        return Env::bool('DEMO_MODE');
    }
}
