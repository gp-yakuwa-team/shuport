<?php

namespace App\Support\Ai;

/**
 * 検証済みの P-01 の応答を、companies の research_* の列（text）に入れる文章に直す。
 * 書き方は SV の決定（2026-12-02）による。uncertain と warnings は保存しない。
 */
final class CompanyResearchText
{
    /**
     * @param  array<string, mixed>  $result  CompanyResearchValidator が返した result
     * @return array<string, string>
     */
    public static function columns(array $result): array
    {
        /** @var array{business_overview: array{text: string}, selection_flow: array{text: string}, strengths: list<array{text: string}>, weaknesses: list<array{text: string}>, interview_questions: list<array{question: string, answer_points: list<string>}>, latest_topics: list<array{title: string, summary: string, published_at: ?string, url: string, source_name: string}>} $result */
        return [
            'research_business_overview' => $result['business_overview']['text'],
            'research_selection_flow' => $result['selection_flow']['text'],
            'research_strengths' => self::bullets($result['strengths']),
            'research_weaknesses' => self::bullets($result['weaknesses']),
            'research_interview_questions' => self::interviewQuestions($result['interview_questions']),
            'research_latest_topics' => self::latestTopics($result['latest_topics']),
        ];
    }

    /**
     * 1件を1行にし、行の頭に「・」を付ける。
     *
     * @param  list<array{text: string}>  $items
     */
    private static function bullets(array $items): string
    {
        return implode("\n", array_map(fn (array $item): string => '・'.$item['text'], $items));
    }

    /**
     * 「質問：」「回答のポイント：」の2行で1組。組の間は空行。ポイントは「／」でつなぐ。
     *
     * @param  list<array{question: string, answer_points: list<string>}>  $items
     */
    private static function interviewQuestions(array $items): string
    {
        return implode("\n\n", array_map(
            fn (array $item): string => '質問：'.$item['question']."\n".'回答のポイント：'.implode('／', $item['answer_points']),
            $items,
        ));
    }

    /**
     * 「タイトル（日付）」「概要」「出典：出典の名前 URL」の3行で1組。組の間は空行。
     * 日付が無いときは、1行目をタイトルだけにする。
     *
     * @param  list<array{title: string, summary: string, published_at: ?string, url: string, source_name: string}>  $items
     */
    private static function latestTopics(array $items): string
    {
        return implode("\n\n", array_map(
            fn (array $item): string => $item['title'].($item['published_at'] !== null ? '（'.$item['published_at'].'）' : '')
                ."\n".$item['summary']
                ."\n".'出典：'.$item['source_name'].' '.$item['url'],
            $items,
        ));
    }
}
