<?php

namespace App\Logic\Membership\DirectDebit\Dto;

readonly class ResetDirectDebitExportsResponse
{
    public function __construct(
        public int $removedExports,
        public int $resetPayers,
    ) {
    }
}
