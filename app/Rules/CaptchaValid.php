<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Session;

class CaptchaValid implements ValidationRule
{
    /**
     * Cocokkan jawaban captcha dengan kode yang tersimpan di session.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $stored = Session::get('captcha_code');

        if (!$stored || !hash_equals((string) $stored, strtoupper(trim((string) $value)))) {
            $fail('Kode captcha tidak sesuai. Silakan coba lagi.');
        }

        // Captcha hanya berlaku satu kali pemakaian.
        Session::forget('captcha_code');
    }
}
