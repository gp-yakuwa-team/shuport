<?php

namespace App\Support\Ai;

use RuntimeException;

/**
 * 4.11 のプロンプトを読み、封筒（task・schema_version・today_jst・input）を付けて返す。
 * 本文は resources/prompts/{番号}/{版}/system.txt、版は config/ai.php で管理する。
 */
final class Prompt
{
    /**
     * @param  array<string, mixed>  $input
     */
    public static function render(string $id, string $task, array $input): string
    {
        $version = config("ai.prompts.versions.{$id}");

        if (! is_string($version) || $version === '') {
            throw new RuntimeException("Prompt version is not configured: {$id}");
        }

        $path = resource_path("prompts/{$id}/{$version}/system.txt");

        if (! is_file($path)) {
            throw new RuntimeException("Prompt file is missing: {$path}");
        }

        $system = file_get_contents($path);

        if ($system === false) {
            throw new RuntimeException("Prompt file is not readable: {$path}");
        }

        $envelope = [
            'task' => $task,
            'schema_version' => (string) config('ai.prompts.schema_version', '1.0'),
            'today_jst' => now('Asia/Tokyo')->format('Y-m-d'),
            'input' => $input,
        ];

        return rtrim($system)."\n\n# 入力\n".json_encode(
            $envelope,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /**
     * システム指示の枠に置く本文（4.11 2.2）。{today_jst} を JST の今日の日付に置き換え、
     * 出力の JSON Schema のファイルを指定したときは、本文の末尾に付ける
     * （本文の「次のJSON Schemaに完全一致するJSONだけを出力する」の「次の」にあたる）。
     */
    public static function system(string $id, string $file = 'system.txt', ?string $schemaFile = null): string
    {
        $system = str_replace('{today_jst}', self::todayJst(), rtrim(self::read($id, $file)));

        if ($schemaFile === null) {
            return $system;
        }

        return $system."\n\n".rtrim(self::read($id, $schemaFile));
    }

    /**
     * プロンプトの版のフォルダにある JSON Schema を配列で返す。
     *
     * @return array<string, mixed>
     */
    public static function schema(string $id, string $file = 'schema.json'): array
    {
        $schema = json_decode(self::read($id, $file), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($schema)) {
            throw new RuntimeException("Prompt schema is not an object: {$id}/{$file}");
        }

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    /**
     * 入力の枠に置く封筒（task・schema_version・today_jst・input。4.11 2.6.1）。
     *
     * @param  array<string, mixed>  $input
     */
    public static function envelope(string $task, array $input): string
    {
        return json_encode([
            'task' => $task,
            'schema_version' => (string) config('ai.prompts.schema_version', '1.0'),
            'today_jst' => self::todayJst(),
            'input' => $input,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function todayJst(): string
    {
        return now('Asia/Tokyo')->format('Y-m-d');
    }

    private static function read(string $id, string $file): string
    {
        $version = config("ai.prompts.versions.{$id}");

        if (! is_string($version) || $version === '') {
            throw new RuntimeException("Prompt version is not configured: {$id}");
        }

        $path = resource_path("prompts/{$id}/{$version}/{$file}");

        if (! is_file($path)) {
            throw new RuntimeException("Prompt file is missing: {$path}");
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException("Prompt file is not readable: {$path}");
        }

        return $content;
    }
}
