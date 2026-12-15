<?php

namespace App\Support\Ai;

/**
 * P-03 の応答の検証（4.11 3.3.3 の出力Schema と 3.3.5 の R-P03）。
 * 応答全体が不正なら InvalidAiResponseException を投げ、ES1通分を保存しない（R-P03-01・04）。
 * 個々の回答の問題（置換タグ・個人情報）は、その回答だけを捨てる（R-P03-07・08・11）。
 * R-P03-09（研究結果が無いときの企業固有の情報の検査）は、語彙の一覧が決まってから足す（SV 回答 2026-12-04）。
 */
class EsDraftValidator
{
    private const TOP_KEYS = ['es_group_id', 'answers', 'warnings'];

    private const ANSWER_KEYS = ['question_id', 'answer', 'count', 'status'];

    private const STATUSES = ['draft', 'transcribed_by_application', 'insufficient_information'];

    private const TAG = '/\[(?:電話番号|学校名|住所|メールアドレス|郵便番号|URL\d+)\]/u';

    /** 置換タグから元の値を推し量る表現（R-P03-11） */
    private const RESTORATION = '/\[(?:電話番号|学校名|住所|メールアドレス|郵便番号)\]\s*(?:は|＝|=|:|：)\s*(?:おそらく|恐らく|たぶん|多分|推定|[0-9０-９「『])/u';

    /** 出力に出た個人情報らしい文字列（R-P03-08。メール・電話・郵便番号・住所） */
    private const PII_PATTERNS = [
        '/(?<![\w.+-])[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}(?![\w.-])/u',
        '/(?<!\d)(?:\+81[- ]?\(?0?\d{1,4}\)?|0\d{1,4})[-ー－ ]?\d{1,4}[-ー－ ]?\d{3,4}(?!\d)/u',
        '/(?<!\d)〒\d{3}[-ー－]?\d{4}(?!\d)/u',
        '/(?:北海道|東京都|(?:京都|大阪)府|(?:青森|岩手|宮城|秋田|山形|福島|茨城|栃木|群馬|埼玉|千葉|神奈川|新潟|富山|石川|福井|山梨|長野|岐阜|静岡|愛知|三重|滋賀|兵庫|奈良|和歌山|鳥取|島根|岡山|広島|山口|徳島|香川|愛媛|高知|福岡|佐賀|長崎|熊本|大分|宮崎|鹿児島|沖縄)県)[^\s、。，,．「」『』（）()\[\]]{1,20}?[0-9０-９]+(?:丁目|番地|番|号|[-‐－ー−][0-9０-９]+)(?:[0-9０-９]+|丁目|番地|番|号|[-‐－ー−])*/u',
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $excluded = [];

    /**
     * @param  array<string, mixed>  $data  AI の応答（JSON をデコードしたもの）
     * @param  list<string>  $questionIds  入力の questions の question_id（資格の設問を除く）
     * @param  list<string>  $loginSecrets  採用サイトの URL・ID・パスワード（復号した値）
     * @return array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}
     *                                                                                                                   （answers のキーは question_id。捨てた回答の answer は null）
     *
     * @throws InvalidAiResponseException
     */
    public function validate(array $data, array $questionIds, array $loginSecrets): array
    {
        $this->errors = [];
        $this->excluded = [];

        $this->checkSchema($data, $questionIds);

        if ($this->errors !== []) {
            throw new InvalidAiResponseException('gemini_invalid_response', $this->errors);
        }

        // R-P03-15：入力と違う es_group_id は、入力の値で上書きして続ける（ES は入力の ID で保存するため、応答の値は使わない）
        $answers = [];

        /** @var list<array{question_id: string, answer: string, count: int, status: string}> $items */
        $items = $data['answers'];

        foreach ($items as $index => $item) {
            $answer = $item['answer'];

            if (preg_match(self::TAG, $answer) === 1 || preg_match(self::RESTORATION, $answer) === 1) {
                // R-P03-07・11
                $this->excluded[] = "/answers/{$index}: discarded (replacement tag)";
                $answer = null;
            } elseif ($this->hasPii($answer, $loginSecrets)) {
                // R-P03-08
                $this->excluded[] = "/answers/{$index}: discarded (personal information)";
                $answer = null;
            }

            $answers[$item['question_id']] = [
                'answer' => $answer,
                // R-P03-02：count はサーバーで数え直す
                'count' => $answer === null ? 0 : mb_strlen($answer),
                'status' => $item['status'],
            ];
        }

        return ['answers' => $answers, 'excluded' => $this->excluded];
    }

    /**
     * @param  list<string>  $questionIds
     */
    private function checkSchema(mixed $data, array $questionIds): void
    {
        if (! $this->object($data, '', self::TOP_KEYS)) {
            return;
        }

        /** @var array<string, mixed> $data */
        if (! is_string($data['es_group_id']) || trim($data['es_group_id']) === '') {
            // R-P03-15：欠落・空はスキーマ違反
            $this->errors[] = '/es_group_id: must be a non-empty string';
        }

        $warnings = $this->list($data['warnings'], '/warnings', 0, 20);

        foreach ($warnings as $index => $warning) {
            // R-P03-06
            if (! is_string($warning)) {
                $this->errors[] = "/warnings/{$index}: must be a string";
            } elseif (mb_strlen($warning) > 300) {
                $this->errors[] = "/warnings/{$index}: must be at most 300 characters";
            }
        }

        $answers = $this->list($data['answers'], '/answers', 1, 30);
        $seen = [];

        foreach ($answers as $index => $item) {
            $path = "/answers/{$index}";

            if (! $this->object($item, $path, self::ANSWER_KEYS)) {
                continue;
            }

            /** @var array<string, mixed> $item */
            if (! is_string($item['answer'])) {
                $this->errors[] = "{$path}/answer: must be a string";
            }

            if (! is_int($item['count']) || $item['count'] < 0) {
                $this->errors[] = "{$path}/count: must be an integer of at least 0";
            }

            if (! in_array($item['status'], self::STATUSES, true)) {
                $this->errors[] = "{$path}/status: must be one of ".implode(', ', self::STATUSES);
            }

            $id = $item['question_id'];

            if (! is_string($id)) {
                $this->errors[] = "{$path}/question_id: must be a string";

                continue;
            }

            // R-P03-01：欠落・重複・未知の ID がない
            if (isset($seen[$id])) {
                $this->errors[] = "{$path}/question_id: is duplicated";
            } elseif (! in_array($id, $questionIds, true)) {
                $this->errors[] = "{$path}/question_id: is not in the input questions";
            }

            $seen[$id] = true;
        }

        foreach ($questionIds as $id) {
            if (! isset($seen[$id])) {
                $this->errors[] = "/answers: question_id {$id} is missing";
            }
        }

        // R-P03-04：件数が入力の設問（資格を除く）と同じ
        if (count($answers) !== count($questionIds)) {
            $this->errors[] = '/answers: must have exactly '.count($questionIds).' items';
        }
    }

    /**
     * 必須のキーがすべてあり、ほかのキーがない（additionalProperties: false）オブジェクトか。
     *
     * @param  list<string>  $keys
     */
    private function object(mixed $value, string $path, array $keys): bool
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->errors[] = ($path === '' ? '/' : $path).': must be an object';

            return false;
        }

        $missing = array_diff($keys, array_keys($value));
        $extra = array_diff(array_keys($value), $keys);

        foreach ($missing as $key) {
            $this->errors[] = "{$path}/{$key}: is required";
        }

        foreach ($extra as $key) {
            $this->errors[] = "{$path}/{$key}: is not allowed";
        }

        return $missing === [];
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $path, int $minItems, int $maxItems): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->errors[] = "{$path}: must be an array";

            return [];
        }

        if (count($value) < $minItems) {
            $this->errors[] = "{$path}: must have at least {$minItems} items";
        }

        if (count($value) > $maxItems) {
            $this->errors[] = "{$path}: must have at most {$maxItems} items";
        }

        return $value;
    }

    /**
     * @param  list<string>  $loginSecrets
     */
    private function hasPii(string $text, array $loginSecrets): bool
    {
        foreach (self::PII_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        foreach ($loginSecrets as $secret) {
            if ($secret !== '' && str_contains($text, $secret)) {
                return true;
            }
        }

        return false;
    }
}
