<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IAM\PasswordResetService;
use App\Mail\PasswordResetMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class PasswordResetController extends Controller
{
    public function __construct(private PasswordResetService $passwordResetService) {}

    /**
     * Kirim link reset password ke email user.
     *
     * POST /api/auth/forgot-password
     * Body: { email: "user@kampus.ac.id" }
     *
     * Selalu mengembalikan 200 meskipun email tidak ditemukan
     * (mencegah email enumeration attack).
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user?->is_active) {
            $plainToken = $this->passwordResetService->createToken($user);

            try {
                Mail::to($user->email)->send(new PasswordResetMail($plainToken, $user->email));
            } catch (\Throwable $e) {
                $this->passwordResetService->catatAudit('password_reset_mail_failed', $request->email, $user, 'Email link reset gagal dikirim.');

                throw $e;
            }

            $this->passwordResetService->catatAudit('password_reset_request', $request->email, $user, 'Link reset password dikirim.');
        } else {
            $this->passwordResetService->catatAudit(
                'password_reset_request_failed',
                $request->email,
                $user,
                $user ? 'Akun nonaktif, link tidak dikirim.' : 'Email tidak terdaftar, link tidak dikirim.'
            );
        }

        // Response yang sama meskipun email tidak ada (security)
        return response()->json([
            'status'  => 'success',
            'message' => 'Jika email terdaftar, link reset password akan dikirimkan.',
        ]);
    }

    /**
     * Proses reset password menggunakan token dari email.
     *
     * POST /api/auth/reset-password
     * Body: { email, token, password, password_confirmation }
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email'                 => 'required|string|email',
            'token'                 => 'required|string',
            'password'              => 'required|string|min:8|confirmed',
        ]);

        $success = $this->passwordResetService->resetPassword(
            $request->email,
            $request->token,
            $request->password
        );

        $user = User::where('email', $request->email)->first();

        $this->passwordResetService->catatAudit(
            $success ? 'password_reset_success' : 'password_reset_failed',
            $request->email,
            $user,
            $success ? 'Password berhasil diganti.' : 'Token tidak valid, sudah dipakai, atau kedaluwarsa.'
        );

        if (!$success) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Token tidak valid, sudah digunakan, atau telah kedaluwarsa.',
            ], 422);
        }

        // Invalidasi semua Sanctum + SSO token milik user setelah reset password
        if ($user) {
            $user->tokens()->delete();
            \App\Models\SsoToken::where('user_id', $user->id)->delete();
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Password berhasil diperbarui. Silakan login kembali.',
        ]);
    }
}
