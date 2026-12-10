<?php

namespace App\Data\Common;

use App\Logic\Common\AccessCodeGeneratorInterface;

/**
 * Sechs Ziffern ohne Leerzeichen: Mail-Programme (Apple Mail, Gmail) erkennen solche Codes und
 * bieten sie zum Einfügen bzw. Kopieren an, und ein Doppelklick markiert den ganzen Code. Die
 * geringe Entropie ist vertretbar, weil der Code nur zusammen mit dem Token des anfragenden
 * Browsers gilt und nach wenigen Fehlversuchen gesperrt wird (siehe `MemberAccessToken`).
 */
readonly class RandomAccessCodeGenerator implements AccessCodeGeneratorInterface
{
    private const int LENGTH = 6;

    public function generate(): string
    {
        return str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
    }
}
