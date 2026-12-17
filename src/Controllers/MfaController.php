<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Security\MfaService;

/** MFA admin (TOTP + recovery codes) dan re-autentikasi untuk aksi sensitif. */
final class MfaController
{
    public function __construct(private App $app) {}

    /** GET /mfa/verify — halaman input kode TOTP/recovery saat login. */
    public function verifyPage(Request $req): Response
    {
        if (!is_int($this->app->session()->get('mfa_pending_user_id'))) {
            return Response::redirect('/login');
        }

        return Response::html($this->app->view()->render('pages/mfa_verify', [
            'title' => 'Verifikasi MFA',
            'csrf' => $this->app->csrf()->token(),
            'error' => null,
            'bare' => true,
        ]));
    }

    /** POST /api/auth/mfa-verify atau POST /mfa/verify */
    public function verifyLogin(Request $req): Response
    {
        $code = $req->str('code');
        try {
            $user = $this->app->auth()->verifyMfaLogin($code, $req->ip);
        } catch (HttpException $e) {
            if ($req->wantsJson()) {
                throw $e;
            }

            return Response::html($this->app->view()->render('pages/mfa_verify', [
                'title' => 'Verifikasi MFA',
                'csrf' => $this->app->csrf()->token(),
                'error' => $e->getMessage(),
                'bare' => true,
            ]), $e->status);
        }


        return $req->wantsJson()
            ? Response::json(['ok' => true, 'role' => $user['role'], 'redirect' => '/', 'csrf' => $this->app->csrf()->token()])
            : Response::redirect('/');
    }

    /** POST /api/auth/reauth — konfirmasi ulang kata sandi (+ MFA jika aktif) sebelum aksi sensitif. */
    public function reauth(Request $req): Response
    {
        $password = (string) ($req->body['password'] ?? '');
        $mfaCode = $req->str('mfa_code');
        $this->app->auth()->reauthenticate($password, $mfaCode !== '' ? $mfaCode : null);

        return Response::json([
            'ok' => true,
            'reauth_valid_sec' => \MotoGuard\Auth\Auth::REAUTH_WINDOW_SEC,
            'csrf' => $this->app->csrf()->token(),
        ]);
    }

    /** GET /api/auth/reauth — apakah konfirmasi ulang masih berlaku (dipakai sebelum membuka tab lampiran). */
    public function reauthStatus(Request $req): Response
    {
        return Response::json(['fresh' => $this->app->auth()->hasRecentReauth()]);
    }

    /** POST /api/admin/mfa/setup — mulai pendaftaran TOTP untuk akun admin/petugas yang login. */
    public function setup(Request $req): Response
    {
        $user = $req->attrs['user'];
        $userId = (int) $user['id'];
        $mfa = new MfaService($this->app->db(), $this->app->clock());
        $enrollment = $mfa->beginEnrollment($userId, (string) $user['email']);
        $this->app->audit()->record($userId, 'mfa_setup_started', 'user', $userId, 'success', null);

        return Response::json([
            'ok' => true,
            'secret' => $enrollment['secret'],
            'provisioning_uri' => $enrollment['provisioning_uri'],
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    /** POST /api/admin/mfa/confirm — aktifkan MFA setelah verifikasi kode TOTP pertama; kembalikan recovery codes sekali tampil. */
    public function confirm(Request $req): Response
    {
        $user = $req->attrs['user'];
        $userId = (int) $user['id'];
        $code = $req->str('code');
        $mfa = new MfaService($this->app->db(), $this->app->clock());
        $recovery = $mfa->confirmEnrollment($userId, $code);
        if ($recovery === null) {
            $this->app->audit()->record($userId, 'mfa_confirm_failed', 'user', $userId, 'failure', null);
            throw HttpException::validation(['code' => 'Kode TOTP tidak sesuai. Pastikan jam perangkat sinkron.']);
        }
        $this->app->audit()->record($userId, 'mfa_enabled', 'user', $userId, 'success', null);

        return Response::json([
            'ok' => true,
            'enabled' => true,
            'recovery_codes' => $recovery,
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    /** POST /api/admin/mfa/disable — matikan MFA (wajib re-auth terkini). */
    public function disable(Request $req): Response
    {
        $user = $req->attrs['user'];
        $userId = (int) $user['id'];
        (new MfaService($this->app->db(), $this->app->clock()))->disable($userId);
        $this->app->audit()->record($userId, 'mfa_disabled', 'user', $userId, 'success', null);

        return Response::json(['ok' => true, 'enabled' => false]);
    }
}
