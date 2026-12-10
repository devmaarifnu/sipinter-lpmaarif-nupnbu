<?php

namespace App\Http\Controllers;

use App\Helpers\MailService;
use App\Models\PasswordReset;
use App\Models\Satpen;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /**
     * Masa berlaku token reset password (menit).
     */
    private const TOKEN_EXPIRY_MINUTES = 30;

    /**
     * Write code on Method
     *
     * @return response()
     */
    public function showForgetPasswordForm()
    {
        return view('auth.forgetPassword');
    }

    /**
     * Write code on Method
     *
     * @return response()
     */
    public function submitForgetPasswordForm(Request $request)
    {
        $request->validate([
            'no_registrasi' => 'required|string',
        ]);

        $satpen = Satpen::where('no_registrasi', $request->no_registrasi)->first();

        /**
         * Pesan sukses dibuat generik (tanpa menampilkan email) untuk mencegah
         * enumerasi akun dan kebocoran alamat email satpen.
         */
        if (!$satpen) {
            return back()->with('success', 'Jika nomor registrasi terdaftar, link reset password akan dikirimkan ke email terkait.');
        }

        $token = Str::random(64);

        PasswordReset::create([
            'email' => $satpen->email,
            'token' => $token,
            'expires_at' => Carbon::now()->addMinutes(self::TOKEN_EXPIRY_MINUTES),
        ]);

        $link_reset = url('auth/reset', $token);
        /**
         * Reset password tidak bisa fire-and-forget: pengguna harus tahu bila
         * email gagal dikirim, jadi pengiriman dilakukan langsung ($defer =
         * false). Tetap tidak melempar exception — hanya mengembalikan status.
         */
        $sent = MailService::send([
            "to" => $satpen->email,
            "subject" => "Reset Password",
            "recipient" => "Operator Sekolah",
            "content" => "<p>Anda dapat mengatur ulang kata sandi dari tautan di bawah ini:</p>
                            <a href='$link_reset' class='cta-button'>Reset Password</a>"
        ], false);

        if (!$sent) {
            return back()->with('error', sprintf(
                "Link reset password gagal dikirim ke email %s. Silakan coba beberapa saat lagi atau hubungi admin.",
                $satpen->email
            ));
        }

        return back()->with('success', 'Jika nomor registrasi terdaftar, link reset password akan dikirimkan ke email terkait.');
    }

    /**
     * Write code on Method
     *
     * @return response()
     */

    public function showResetPasswordForm($token) {
        $tokenReset = PasswordReset::where(['token'=> $token])->first();
        if (!$tokenReset || $this->tokenExpired($tokenReset)) {
            return redirect()->route('forgot')->with('error', 'Link reset tidak valid atau sudah kedaluwarsa.');
        }
        return view('auth.forgetPasswordLink', ['token' => $token]);
    }

    /**
     * Write code on Method
     *
     * @return response()
     */
    public function submitResetPasswordForm(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'new_password' => 'required|string|min:8',
            'password_confirm' => 'required|same:new_password'

        ]);

        $updatePassword = PasswordReset::where([
                'email' => $request->email,
                'token' => $request->token
            ])->first();


        if(!$updatePassword || $this->tokenExpired($updatePassword)){
            return back()->with('error', 'Link reset tidak valid atau sudah kedaluwarsa.');
        }

        $satpen = Satpen::where('email', $request->email)->first();
        if (!$satpen) {
            return back()->with('error', 'Link reset tidak valid.');
        }

        User::where('id_user', '=', $satpen->id_user)
            ->update(['password' => Hash::make($request->new_password)]);

        PasswordReset::where(['email'=> $request->email])->delete();

        return redirect()->route('login')->with('success', 'Password anda telah diganti!');

    }

    /**
     * @return bool
     */
    private function tokenExpired(PasswordReset $tokenReset): bool
    {
        return $tokenReset->expires_at !== null
            && Carbon::now()->greaterThan($tokenReset->expires_at);
    }
}
