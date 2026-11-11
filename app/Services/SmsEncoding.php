<?php

namespace App\Services;

class SmsEncoding
{
    public static function estimate(string $body): array
    {
        $basic = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $extension = "\f^{}\\[~]|€";
        $units = 0;
        foreach (mb_str_split($body) as $char) {
            if (mb_strpos($basic, $char) !== false) {
                $units++;
            } elseif (mb_strpos($extension, $char) !== false) {
                $units += 2;
            } else {
                $units = strlen(mb_convert_encoding($body, 'UTF-16BE', 'UTF-8')) / 2;

                return ['Unicode', (int) ($units <= 70 ? 1 : ceil($units / 67))];
            }
        }

        return ['GSM-7', (int) ($units <= 160 ? 1 : ceil($units / 153))];
    }
}
