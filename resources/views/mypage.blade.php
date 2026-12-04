@extends('layouts.app')

@section('title', 'マイページ')
@section('page', 'mypage')

@section('content')
    <div class="mx-auto max-w-content-width">
        <header class="sticky top-0 z-10 -mx-space-4 -mt-space-4 flex items-center justify-between gap-space-4 border-b border-border bg-bg-page px-space-4 py-space-3 md:-mx-space-8 md:-mt-space-6 md:px-space-8">
            <div class="min-w-0">
                <h1 class="text-heading font-bold text-text-primary">マイページ</h1>
                <p class="mt-1 text-caption text-text-muted sm:text-body">ES作成の参照元となるプロフィールを管理します</p>
            </div>
            <button type="submit" form="profile-form" class="inline-flex h-control-height-pc shrink-0 items-center gap-space-2 rounded-lg bg-brand-main px-space-4 text-body font-bold text-action-primary-text hover:bg-brand-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60">
                保存
            </button>
        </header>

        <p id="load-error" class="mt-space-4 rounded-lg border border-error-border bg-error-bg px-space-4 py-space-3 text-body text-error-text" role="alert" hidden>
            プロフィールを読み込めませんでした。時間をおいて再度お試しください。
        </p>

        <section class="mt-space-4 rounded-lg border border-warning-border bg-warning-bg px-space-4 py-space-4 text-warning-text" aria-label="個人情報に関する注意">
            <div>
                <h2 class="font-bold">個人情報データ最小化方針・セキュリティ注意書き</h2>
                <p class="mt-1 text-caption leading-relaxed sm:text-body">
                    氏名・生年月日・住所・電話番号・顔写真などの個人情報は入力しないでください。
                </p>
            </div>
        </section>

        <p id="form-error" class="mt-space-4 rounded-lg border border-error-border bg-error-bg px-space-4 py-space-3 text-body text-error-text" role="alert" tabindex="-1" hidden></p>
        <p id="save-complete" class="mt-space-4 rounded-lg border border-border bg-selected-bg px-space-4 py-space-3 text-body text-navy" role="status" hidden>
            プロフィールを保存しました。
        </p>

        <form id="profile-form" class="mt-space-4">
            <div class="flex flex-wrap gap-space-3" role="tablist" aria-label="プロフィールの種類">
                <button id="tab-required" type="button" role="tab" aria-selected="true" aria-controls="panel-required" class="inline-flex min-h-10 items-center border-b-2 border-brand-main bg-bg-surface px-space-4 py-space-2 text-body font-bold text-brand-main focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring">
                    プロフィール
                </button>
                <button id="tab-optional" type="button" role="tab" aria-selected="false" aria-controls="panel-optional" class="inline-flex min-h-10 items-center border-b-2 border-transparent bg-bg-surface px-space-4 py-space-2 text-body text-text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring">
                    任意プロフィール
                </button>
            </div>

            <div id="panel-required" role="tabpanel" aria-labelledby="tab-required" class="space-y-space-4">
                <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                    <div class="mb-space-4 flex items-start justify-between gap-space-3">
                        <div>
                            <div>
                                <h2 class="text-subheading font-bold">学歴</h2>
                            </div>
                        </div>
                    </div>
                    <div id="educations" class="space-y-space-3">
                        <div class="education-row relative grid gap-space-3 rounded-md bg-bg-page p-space-3 sm:grid-cols-2">
                            <div class="min-w-0">
                                <label for="mypage-school-name" class="text-caption font-bold text-text-secondary">学校名</label>
                                <div class="relative mt-space-2">
                                    <input id="mypage-school-name" type="text" maxlength="50" placeholder="例: 東京未来大学" class="block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface pl-space-3 pr-space-8 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc" data-field="school_name">
                                    <button type="button" aria-label="学校名をコピー" data-copy-target="mypage-school-name" class="absolute right-0 top-1/2 flex h-space-8 w-space-8 -translate-y-1/2 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                                </div>
                            </div>
                            <div class="min-w-0">
                                <label for="mypage-department" class="text-caption font-bold text-text-secondary">学部・学科</label>
                                <div class="relative mt-space-2">
                                    <input id="mypage-department" type="text" maxlength="50" placeholder="例: 経済学部 経済学科" class="block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface pl-space-3 pr-space-8 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc" data-field="department">
                                    <button type="button" aria-label="学部・学科をコピー" data-copy-target="mypage-department" class="absolute right-0 top-1/2 flex h-space-8 w-space-8 -translate-y-1/2 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                                </div>
                            </div>
                            <fieldset class="min-w-0">
                                <legend class="block text-caption font-bold text-text-secondary">年月</legend>
                                <input type="month" min="1900-01" max="2100-12" aria-label="年月" class="mt-space-2 block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc" data-field="enrollment_ym">
                            </fieldset>
                            <fieldset class="min-w-0">
                                <legend class="block text-caption font-bold text-text-secondary">区分</legend>
                                <select aria-label="学歴の区分" data-field="education_type" class="mt-space-2 block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 text-body text-text-primary focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc">
                                    <option value="">選択してください</option>
                                    <option value="入学">入学</option>
                                    <option value="卒業">卒業</option>
                                    <option value="卒業見込み">卒業見込み</option>
                                    <option value="中退">中退</option>
                                </select>
                                <input type="hidden" data-field="graduation_ym">
                            </fieldset>
                            <button type="button" aria-label="この学歴を削除" disabled class="group absolute right-space-2 top-space-2 inline-flex h-10 w-10 items-center justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60">
                                <span aria-hidden="true" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-subheading font-bold leading-none text-text-muted transition-colors group-hover:bg-border group-focus-visible:bg-border">×</span>
                            </button>
                        </div>
                    </div>
                    <button id="btn-add-education" type="button" aria-label="学歴を追加" class="mx-auto mt-space-4 flex h-control-height-sp w-control-height-sp items-center justify-center rounded-md border border-text-secondary bg-bg-surface text-subheading font-bold text-text-primary hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60 md:h-control-height-pc md:w-control-height-pc">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>

                <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                    <div class="mb-space-4 flex items-start justify-between gap-space-3">
                        <div>
                            <div>
                                <h2 class="text-subheading font-bold">① 自己PR &amp; ② ガクチカ</h2>
                                <p class="text-caption text-text-muted">ES作成時に参照する自己分析データです</p>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-space-4">
                        <div>
                            <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                <label for="self-pr" class="text-body font-bold">① 自己PR</label>
                                <button type="button" aria-label="自己PRをコピー" data-copy-target="self-pr" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                            </div>
                            <textarea id="self-pr" rows="4" maxlength="1000" placeholder="自分の強みや経験を記入してください（1,000字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                        </div>
                        <div>
                            <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                <label for="gakuchika" class="text-body font-bold">② ガクチカ（学生時代に力を入れたこと）</label>
                                <button type="button" aria-label="ガクチカをコピー" data-copy-target="gakuchika" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                            </div>
                            <textarea id="gakuchika" rows="4" maxlength="1000" placeholder="学生時代に力を入れたことを記入してください（1,000字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                        </div>
                    </div>
                </section>

                <div class="space-y-space-4">
                    <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                        <div class="mb-space-4">
                            <h2 class="text-subheading font-bold">③ 長所 / 短所</h2>
                        </div>
                        <div class="space-y-space-4">
                            <div>
                                <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                    <label for="strengths" class="text-body font-bold">長所</label>
                                    <button type="button" aria-label="長所をコピー" data-copy-target="strengths" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                                </div>
                                <textarea id="strengths" rows="4" maxlength="1000" placeholder="長所（1,000字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                            </div>
                            <div>
                                <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                    <label for="weaknesses" class="text-body font-bold">短所</label>
                                    <button type="button" aria-label="短所をコピー" data-copy-target="weaknesses" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                                </div>
                                <textarea id="weaknesses" rows="4" maxlength="1000" placeholder="短所（1,000字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                        <div class="mb-space-4 flex items-start justify-between gap-space-3">
                            <div>
                                <h2 class="text-subheading font-bold">資格</h2>
                            </div>
                        </div>
                        <label class="mb-space-3 inline-flex items-center gap-space-2 text-body">
                            <input id="has-qual-no" type="checkbox" class="h-4 w-4 rounded border-border text-brand-main focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring">
                            資格なし
                        </label>
                        <div id="qualifications" class="space-y-space-2">
                            @for ($qualification = 0; $qualification < 3; $qualification++)
                                <div class="qualification-row relative flex flex-col items-end gap-space-2 rounded-md bg-bg-page p-space-3 sm:flex-row sm:gap-space-4">
                                    <div class="min-w-0 block w-full text-caption font-bold text-text-secondary sm:flex-1">
                                        <label for="qualification-name-{{ $qualification }}" class="text-caption font-bold text-text-secondary">資格名</label>
                                        <div class="relative mt-space-2">
                                            <input id="qualification-name-{{ $qualification }}" type="text" maxlength="40" placeholder="資格名（40字以内）" aria-label="資格名" class="block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface pl-space-3 pr-space-8 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc" data-field="name">
                                            <button type="button" aria-label="資格名をコピー" data-copy-target="qualification-name-{{ $qualification }}" class="absolute right-0 top-1/2 flex h-space-8 w-space-8 -translate-y-1/2 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                                        </div>
                                    </div>
                                    <fieldset class="min-w-0 block w-full text-caption font-bold text-text-secondary sm:w-64 sm:flex-none">
                                        <legend class="block">取得年月</legend>
                                        <input type="month" min="1900-01" max="2100-12" aria-label="取得年月" class="mt-space-2 block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc" data-field="acquired_ym">
                                    </fieldset>
                                    <fieldset class="min-w-0 block w-full text-caption font-bold text-text-secondary sm:w-40 sm:flex-none">
                                        <legend class="block">状態</legend>
                                        <select aria-label="資格の状態" data-qualification-status class="mt-space-2 block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 text-body text-text-primary focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc">
                                            <option value="">選択してください</option>
                                            <option value="合格">合格</option>
                                            <option value="認定">認定</option>
                                            <option value="取得">取得</option>
                                            <option value="その他">その他</option>
                                        </select>
                                    </fieldset>
                                    <button type="button" aria-label="この資格を削除" class="group absolute right-space-2 top-space-2 inline-flex h-10 w-10 items-center justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60">
                                        <span aria-hidden="true" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-subheading font-bold leading-none text-text-muted transition-colors group-hover:bg-border group-focus-visible:bg-border">×</span>
                                    </button>
                                </div>
                            @endfor
                        </div>
                        <button id="btn-add-qualification" type="button" aria-label="資格を追加" class="mx-auto mt-space-3 mb-space-8 flex h-control-height-sp w-control-height-sp items-center justify-center rounded-md border border-text-secondary bg-bg-surface text-subheading font-bold text-text-primary hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60 md:h-control-height-pc md:w-control-height-pc">
                            <span aria-hidden="true">＋</span>
                        </button>
                    </section>
                </div>
            </div>

            <div id="panel-optional" role="tabpanel" aria-labelledby="tab-optional" class="space-y-space-4" hidden>
                <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                    <div class="mb-space-4 flex items-center justify-between gap-space-3">
                        <div>
                            <div>
                                <h2 class="text-subheading font-bold">任意プロフィール</h2>
                                <p class="text-caption text-text-muted">企業ごとのES作成で参照する任意情報です</p>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-space-4">
                        <div>
                            <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                <label for="academic-other" class="text-body font-bold">⑤ 学業以外で力を入れたこと</label>
                                <button type="button" aria-label="学業以外で力を入れたことをコピー" data-copy-target="academic-other" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                            </div>
                            <textarea id="academic-other" rows="4" maxlength="1000" placeholder="ボランティア活動や地域コミュニティでのイベント企画・運用など..." class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                        </div>
                        <div>
                            <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                <label for="club" class="text-body font-bold">⑥ クラブ・サークル活動</label>
                                <button type="button" aria-label="クラブ・サークル活動をコピー" data-copy-target="club" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                            </div>
                            <textarea id="club" rows="4" maxlength="1000" placeholder="クラブ・サークルでの活動を記入してください（1,000字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                        </div>
                        <div>
                            <div class="mb-space-2 flex items-start justify-between gap-space-2">
                                <label for="hobby" class="text-body font-bold">⑦ 趣味・特技</label>
                                <button type="button" aria-label="趣味・特技をコピー" data-copy-target="hobby" class="flex h-space-8 w-space-8 shrink-0 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"></button>
                            </div>
                            <textarea id="hobby" rows="4" maxlength="200" placeholder="趣味・特技（200字以内）" class="block w-full rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring"></textarea>
                        </div>
                    </div>
                </section>

                <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                    <div>
                        <h2 class="text-subheading font-bold">リンク</h2>
                        <p class="mt-1 text-caption text-text-muted">本名が含まれるURLは登録しないでください。最大5件まで登録できます。</p>
                    </div>
                    <div id="links" class="mt-space-3 space-y-space-3"></div>
                    <button id="btn-add-link" type="button" aria-label="リンクを追加" class="mx-auto mt-space-3 flex h-control-height-sp w-control-height-sp items-center justify-center rounded-md border border-text-secondary bg-bg-surface text-subheading font-bold text-text-primary hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60 md:h-control-height-pc md:w-control-height-pc">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>

                <section class="rounded-lg border border-border bg-bg-surface p-space-4 sm:p-space-6">
                    <div>
                        <h2 class="text-subheading font-bold">自由記述</h2>
                        <p class="mt-1 text-caption text-text-muted">AI生成時の補足情報として利用します。最大5組まで登録できます。</p>
                    </div>
                    <div id="free-entries" class="mt-space-3 space-y-space-3"></div>
                    <button id="btn-add-free" type="button" aria-label="自由記述を追加" class="mx-auto mt-space-3 flex h-control-height-sp w-control-height-sp items-center justify-center rounded-md border border-text-secondary bg-bg-surface text-subheading font-bold text-text-primary hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60 md:h-control-height-pc md:w-control-height-pc">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>
            </div>
        </form>
    </div>
    @vite('resources/js/screens/mypage.js')
@endsection
