<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 最新トピックスの廃止（2026-12-11 の決定）に伴い、companies のトピックス系の列を落とす。
 * research_latest_topics は企業研究の項目、topics_* は P-02（トピックス再取得）専用の列。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'research_latest_topics',
                'topics_fetched_at',
                'topics_search_suggestions_html',
                'topics_source_links',
                'topics_search_queries',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->text('research_latest_topics')->nullable();
            $table->timestampTz('topics_fetched_at')->nullable();
            $table->text('topics_search_suggestions_html')->nullable();
            $table->jsonb('topics_source_links')->nullable();
            $table->jsonb('topics_search_queries')->nullable();
        });
    }
};
