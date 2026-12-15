@extends('layouts.app')

@section('title', 'マイページ')
@section('page', 'mypage')

@section('content')
    <div class="mx-auto max-w-[880px]">
        <header class="sticky top-0 z-10 -mx-7 -mt-6 flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-100 px-7 py-3">
            <div class="min-w-0">
                <h1 class="text-[22px] font-bold text-navy">マイページ</h1>
                <p class="mt-1 text-xs text-slate-500 sm:text-sm">ES作成の参照元となるプロフィールを管理します</p>
            </div>
            <button type="submit" form="profile-form" class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm hover:bg-navy focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                保存
            </button>
        </header>

        <p id="load-error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert" hidden>
            プロフィールを読み込めませんでした。時間をおいて再度お試しください。
        </p>

        <section class="mt-4 rounded-xl border border-orange-200 bg-orange-50 px-4 py-4 text-sm text-orange-800" aria-label="個人情報に関する注意">
            <div>
                <h2 class="font-bold">個人情報データ最小化方針・セキュリティ注意書き</h2>
                <p class="mt-1 text-xs leading-relaxed sm:text-sm">
                    氏名・生年月日・住所・電話番号・顔写真などの個人情報は入力しないでください。
                </p>
            </div>
        </section>

        <p id="form-error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert" tabindex="-1" hidden></p>
        <p id="save-complete" class="mt-4 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" role="status" hidden>
            プロフィールを保存しました。
        </p>

        <form id="profile-form" class="mt-4">
            <div class="flex flex-wrap gap-3" role="tablist" aria-label="プロフィールの種類">
                <button id="tab-required" type="button" role="tab" aria-selected="true" aria-controls="panel-required" class="inline-flex min-h-10 items-center border-b-2 border-brand bg-white px-4 py-2 text-sm font-bold text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                    プロフィール
                </button>
                <button id="tab-optional" type="button" role="tab" aria-selected="false" aria-controls="panel-optional" class="inline-flex min-h-10 items-center border-b-2 border-transparent bg-white px-4 py-2 text-sm text-slate-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                    任意プロフィール
                </button>
            </div>

            <div id="panel-required" role="tabpanel" aria-labelledby="tab-required" class="space-y-4">
                <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="mb-4 flex items-start justify-between gap-3">
                        <div>
                            <div>
                                <h2 class="text-base font-bold text-slate-800">学歴</h2>
                            </div>
                        </div>
                    </div>
                    <div id="educations" class="space-y-space-3">
                        <div class="education-row relative grid gap-space-3 rounded-md bg-bg-page p-space-3 sm:grid-cols-2">
                            <div class="min-w-0">
                                <label for="mypage-school-name" class="text-xs font-bold text-slate-600">学校名</label>
                                <input id="mypage-school-name" type="text" maxlength="50" placeholder="例: 東京未来大学" class="block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="school_name">
                            </div>
                            <div class="min-w-0">
                                <label for="mypage-department" class="text-xs font-bold text-slate-600">学部・学科</label>
                                <input id="mypage-department" type="text" maxlength="50" placeholder="例: 経済学部 経済学科" class="block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="department">
                            </div>
                            <fieldset class="min-w-0">
                                <legend class="block text-caption font-bold text-text-secondary">入学年月</legend>
                                <input type="month" class="mt-2 block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="enrollment_ym">
                            </fieldset>
                            <fieldset class="min-w-0">
                                <legend class="block text-caption font-bold text-text-secondary">卒業・卒業見込年月</legend>
                                <input type="month" class="mt-2 block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="graduation_ym">
                            </fieldset>
                            <button type="button" aria-label="この学歴を削除" disabled class="group absolute right-2 top-2 inline-flex h-10 w-10 items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                                <span aria-hidden="true" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-base font-bold leading-none text-slate-500 transition-colors group-hover:bg-border group-hover:bg-slate-200 group-focus-visible:bg-slate-200">×</span>
                            </button>
                        </div>
                    </div>
                    <button id="btn-add-education" type="button" aria-label="学歴を追加" class="mx-auto mt-4 flex h-11 w-11 items-center justify-center rounded-xl border border-slate-300 bg-white text-base font-bold text-slate-700 hover:bg-brand-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="mb-4 flex items-start justify-between gap-3">
                        <div>
                            <div>
                                <h2 class="text-base font-bold text-slate-800">① 自己PR &amp; ② ガクチカ</h2>
                                <p class="text-xs text-slate-500">ES作成時に参照する自己分析データです</p>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <label for="self-pr" class="text-sm font-bold">① 自己PR</label>
                            </div>
                            <textarea id="self-pr" rows="4" maxlength="1000" placeholder="自分の強みや経験を記入してください（1,000字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                        </div>
                        <div>
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <label for="gakuchika" class="text-sm font-bold">② ガクチカ（学生時代に力を入れたこと）</label>
                            </div>
                            <textarea id="gakuchika" rows="4" maxlength="1000" placeholder="学生時代に力を入れたことを記入してください（1,000字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                        </div>
                    </div>
                </section>

                <div class="space-y-4">
                    <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                        <div class="mb-4">
                            <h2 class="text-base font-bold text-slate-800">③ 長所 / 短所</h2>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <div class="mb-2 flex items-start justify-between gap-2">
                                    <label for="strengths" class="text-sm font-bold">長所</label>
                                </div>
                                <textarea id="strengths" rows="4" maxlength="1000" placeholder="長所（1,000字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                            </div>
                            <div>
                                <div class="mb-2 flex items-start justify-between gap-2">
                                    <label for="weaknesses" class="text-sm font-bold">短所</label>
                                </div>
                                <textarea id="weaknesses" rows="4" maxlength="1000" placeholder="短所（1,000字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                        <div class="mb-4 flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-slate-800">資格</h2>
                            </div>
                        </div>
                        <div class="mb-3 flex items-center gap-4" role="radiogroup" aria-label="資格の有無">
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input id="has-qual-yes" type="radio" name="has_qualifications" value="true" class="h-4 w-4 accent-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                                資格あり
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input id="has-qual-no" type="radio" name="has_qualifications" value="false" class="h-4 w-4 accent-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                                資格なし
                            </label>
                        </div>
                        <div id="qualifications" class="space-y-2">
                            @for ($qualification = 0; $qualification < 3; $qualification++)
                                <div class="qualification-row relative flex flex-col items-end gap-space-2 rounded-md bg-bg-page p-space-3 sm:flex-row sm:gap-space-4">
                                    <div class="min-w-0 block w-full text-xs font-bold text-slate-600 sm:flex-1">
                                        <label for="qualification-name-{{ $qualification }}" class="text-xs font-bold text-slate-600">資格名</label>
                                        <input id="qualification-name-{{ $qualification }}" type="text" maxlength="40" placeholder="資格名（40字以内）" aria-label="資格名" class="block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="name">
                                    </div>
                                    <fieldset class="min-w-0 block w-full text-xs font-bold text-slate-600 sm:w-64 sm:flex-none">
                                        <legend class="block">取得年月</legend>
                                        <input type="month" aria-label="取得年月" class="mt-2 block h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand disabled:cursor-not-allowed disabled:bg-slate-50" data-field="acquired_ym">
                                    </fieldset>
                                    <button type="button" aria-label="この資格を削除" class="group absolute right-2 top-2 inline-flex h-10 w-10 items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                                        <span aria-hidden="true" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-base font-bold leading-none text-slate-500 transition-colors group-hover:bg-border group-hover:bg-slate-200 group-focus-visible:bg-slate-200">×</span>
                                    </button>
                                </div>
                            @endfor
                        </div>
                        <button id="btn-add-qualification" type="button" aria-label="資格を追加" class="mx-auto mt-3 flex h-11 w-11 items-center justify-center rounded-xl border border-slate-300 bg-white text-base font-bold text-slate-700 hover:bg-brand-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                            <span aria-hidden="true">＋</span>
                        </button>
                    </section>
                </div>
            </div>

            <div id="panel-optional" role="tabpanel" aria-labelledby="tab-optional" class="space-y-4" hidden>
                <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <div>
                            <div>
                                <h2 class="text-base font-bold text-slate-800">任意プロフィール</h2>
                                <p class="text-xs text-slate-500">企業ごとのES作成で参照する任意情報です</p>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <label for="academic-other" class="text-sm font-bold">⑤ 学業以外で力を入れたこと</label>
                            </div>
                            <textarea id="academic-other" rows="4" maxlength="1000" placeholder="ボランティア活動や地域コミュニティでのイベント企画・運用など..." class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                        </div>
                        <div>
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <label for="club" class="text-sm font-bold">⑥ クラブ・サークル活動</label>
                            </div>
                            <textarea id="club" rows="4" maxlength="1000" placeholder="クラブ・サークルでの活動を記入してください（1,000字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                        </div>
                        <div>
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <label for="hobby" class="text-sm font-bold">⑦ 趣味・特技</label>
                            </div>
                            <textarea id="hobby" rows="4" maxlength="200" placeholder="趣味・特技（200字以内）" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm placeholder:text-slate-400 outline-none focus:border-brand"></textarea>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-800">リンク</h2>
                        <p class="mt-1 text-xs text-slate-500">本名が含まれるURLは登録しないでください。最大5件まで登録できます。</p>
                    </div>
                    <div id="links" class="mt-3 space-y-3"></div>
                    <button id="btn-add-link" type="button" aria-label="リンクを追加" class="mx-auto mt-3 flex h-11 w-11 items-center justify-center rounded-xl border border-slate-300 bg-white text-base font-bold text-slate-700 hover:bg-brand-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-800">自由記述</h2>
                        <p class="mt-1 text-xs text-slate-500">AI生成時の補足情報として利用します。最大5組まで登録できます。</p>
                    </div>
                    <div id="free-entries" class="mt-3 space-y-3"></div>
                    <button id="btn-add-free" type="button" aria-label="自由記述を追加" class="mx-auto mt-3 flex h-11 w-11 items-center justify-center rounded-xl border border-slate-300 bg-white text-base font-bold text-slate-700 hover:bg-brand-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">
                        <span aria-hidden="true">＋</span>
                    </button>
                </section>
            </div>
        </form>
    </div>
@endsection
