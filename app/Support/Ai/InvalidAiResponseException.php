<?php

namespace App\Support\Ai;

use RuntimeException;

/**
 * AI の応答が JSON Schema またはアプリ側の規則（R-xx）に合わないときに投げる。
 * reason は理由コード（4.11 2.7.2。gemini_invalid_response・grounded_unverified など）。
 * errors は修復リトライで AI に伝える「パスと理由」（4.11 2.6.3）。応答の本文は含めない。
 */
class InvalidAiResponseException extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly string $reason, public readonly array $errors = [])
    {
        parent::__construct($reason);
    }
}
