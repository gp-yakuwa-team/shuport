<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 企業研究の進み具合（research_stage）と、実行された検索クエリの保存先を companies に足す
 * （2026-12-10 の企業詳細モーダル改善。画面詳細（M1）の文書改訂は SV 宿題として別途行う）。
 * research_stage は searching（1段目）／formatting（2段目）／null（実行していない）で、
 * 詳細APIがプログレスバーの表示に使う。検索クエリは groundingMetadata の webSearchQueries の控え。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('research_stage')->nullable();
            $table->jsonb('research_search_queries')->nullable();
            $table->jsonb('topics_search_queries')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['research_stage', 'research_search_queries', 'topics_search_queries']);
        });
    }
};
