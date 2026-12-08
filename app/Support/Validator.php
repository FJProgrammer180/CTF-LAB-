<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Validator input server-side.
 *
 * Semua aturan dijalankan di server. Validasi JavaScript hanya untuk
 * kenyamanan pengguna dan TIDAK dianggap sebagai pengamanan.
 */
final class Validator
{
    /** @var array<string,string> */
    private static array $labels = [
        'username'      => 'Username',
        'email'         => 'Email',
        'password'      => 'Password',
        'password_confirm' => 'Konfirmasi password',
        'terms'         => 'Persetujuan syarat penggunaan',
        'display_name'  => 'Nama tampilan',
        'bio'           => 'Bio',
        'avatar'        => 'Avatar',
        'theme'         => 'Tema',
        'language'      => 'Bahasa',
        'current_password' => 'Password saat ini',
        'new_password'  => 'Password baru',
        'new_password_confirm' => 'Konfirmasi password baru',
        'challenge_id'  => 'ID challenge',
        'flag'          => 'Flag',
    ];

    /**
     * @param array<string,mixed>  $data
     * @param array<string,string> $rules contoh: ['username' => 'required|min:3|max:24']
     * @return array{valid:bool, errors:array<string,string>}
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $label = self::$labels[$field] ?? ucfirst(str_replace('_', ' ', $field));

            foreach (explode('|', $ruleString) as $rule) {
                if ($rule === '') {
                    continue;
                }

                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                // 'required' & 'accepted' harus selalu dievaluasi; aturan lain
                // dilewati bila nilai kosong dan field tidak wajib.
                if (!in_array($name, ['required', 'accepted'], true) && self::isEmpty($value)) {
                    continue;
                }

                $message = self::apply($name, $param, $value, $data, $label);

                if ($message !== null) {
                    $errors[$field] = $message;
                    break;
                }
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors];
    }

    /**
     * @param mixed $value
     */
    private static function isEmpty($value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    /**
     * @param mixed $value
     * @param array<string,mixed> $data
     */
    private static function apply(string $rule, ?string $param, $value, array $data, string $label): ?string
    {
        switch ($rule) {
            case 'required':
                if (self::isEmpty($value)) {
                    return $label . ' wajib diisi.';
                }

                return null;

            case 'email':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    return $label . ' harus berupa alamat email yang valid.';
                }
                if (strlen($value) > 190) {
                    return $label . ' terlalu panjang (maksimal 190 karakter).';
                }

                return null;

            case 'min':
                $min = (int) $param;
                if (!is_string($value) || mb_strlen($value) < $min) {
                    return sprintf('%s minimal %d karakter.', $label, $min);
                }

                return null;

            case 'max':
                $max = (int) $param;
                if (!is_string($value) || mb_strlen($value) > $max) {
                    return sprintf('%s maksimal %d karakter.', $label, $max);
                }

                return null;

            case 'regex':
                if (!is_string($value) || preg_match((string) $param, $value) !== 1) {
                    return $label . ' memiliki format yang tidak valid.';
                }

                return null;

            case 'same':
                if (!is_string($value) || !is_string($data[$param] ?? null) || $value !== $data[$param]) {
                    return $label . ' tidak cocok.';
                }

                return null;

            case 'accepted':
                if (!in_array($value, ['1', 1, true, 'on', 'yes'], true)) {
                    return 'Anda harus menyetujui ' . lcfirst($label) . '.';
                }

                return null;

            case 'in':
                $allowed = explode(',', (string) $param);
                if (!in_array((string) $value, $allowed, true)) {
                    return $label . ' tidak valid.';
                }

                return null;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    return $label . ' harus berupa bilangan bulat.';
                }

                return null;

            case 'string':
                if (!is_string($value)) {
                    return $label . ' tidak valid.';
                }

                return null;

            default:
                return null;
        }
    }
}
