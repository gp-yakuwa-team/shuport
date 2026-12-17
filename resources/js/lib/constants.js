// 確定した区分値（DB定義書 v7 のチェック制約・基本設計書 v16 5.4 と一致させる）

// 新規登録（No.2）で signUp の options.data に入れて送る規約の版。
// DB のトリガーが users.terms_version に写す（送らないと登録が失敗する。DB定義書 v7）。
// （仮）規約の本文が確定したら、版と本文をあわせて直す（2026-11-30 確認）。
export const TERMS_VERSION = 'v1';

// 企業追加（No.6）で「登録してESを作成」したが企業研究を始めなかったとき、
// ES作成（No.7）を開いてから理由を表示するために、案内の文言を渡す sessionStorage のキー（v0.2 3.4）
export const COMPANY_CREATE_NOTICE_KEY = 'shuport:company-create-notice';

// 画面を移る保存（企業追加など）の後に、移った先の画面でトーストを出すために、
// 文言を渡す sessionStorage のキー（lib/feedback.js。2026年12月15日 決定）
export const QUEUED_TOAST_KEY = 'shuport:queued-toast';

// 共通ナビを折りたたんだ状態を、画面を移っても保つための localStorage のキー。
// レイアウト（layouts/app.blade.php）の head のスクリプトにも同じ値を書いている
export const SIDEBAR_STATE_KEY = 'shuport:sidebar';

// 業界（17区分。companies.industry のチェック制約）
export const INDUSTRIES = [
    'メーカー（機械・電機・自動車）',
    'メーカー（素材・化学）',
    'メーカー（食品・日用品・医薬品）',
    '商社',
    '小売・流通',
    '金融（銀行・証券・保険）',
    'IT・ソフトウェア・通信',
    '広告・出版・マスコミ',
    'コンサルティング',
    '建設・不動産',
    '運輸・物流',
    '電力・ガス・エネルギー',
    '人材・教育',
    '医療・福祉',
    'ホテル・旅行・外食・レジャー',
    '官公庁・団体',
    'その他',
];

// 選考ステータス（9種。基本設計書 v16 5.4）
export const SELECTION_STATUSES = [
    '検討中',
    'エントリー済み',
    '書類選考中',
    '一次面接',
    '二次面接',
    '最終面接',
    '内定',
    'お見送り',
    '辞退',
];

// 予定の種別（4種）
export const EVENT_TYPES = ['面接', 'ES締切', '説明会', 'その他'];

// ES 設問の種類（9種。es_answers.item_type のチェック制約）
export const QUESTION_TYPES = [
    '自己PR',
    'ガクチカ',
    '長所・短所',
    '志望動機',
    '資格',
    '学業以外で力を入れたこと',
    'クラブ・サークル',
    '趣味・特技',
    '自由',
];
