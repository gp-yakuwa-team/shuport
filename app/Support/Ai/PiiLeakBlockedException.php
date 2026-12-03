<?php

namespace App\Support\Ai;

use RuntimeException;

/**
 * 送る直前の残存検査で個人情報が見つかり、送信を中止したときに投げる（4.11 2.4.4）。
 * メッセージは理由コード（pii_leak_blocked）と検査ID だけで、本文は含めない。
 */
class PiiLeakBlockedException extends RuntimeException
{
    public function __construct(public readonly string $checkId)
    {
        parent::__construct("pii_leak_blocked ({$checkId})");
    }
}
