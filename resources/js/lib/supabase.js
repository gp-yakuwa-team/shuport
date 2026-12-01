import { createClient } from '@supabase/supabase-js';

// Supabase のクライアント（画面用）。
// URL と公開キー（anon key）は、レイアウトが出力する meta タグから読む。
// 秘密キー（secret key）はブラウザに渡さない（基本設計書 v16 6.1）。
// 環境変数が未設定の環境では null になり、認証を使う画面は動作しない。
const url = document.querySelector('meta[name="supabase-url"]')?.content;
const anonKey = document.querySelector('meta[name="supabase-anon-key"]')?.content;

// 認証メールのリンクから戻ってきたときの種類（確認メールなら 'signup'、再設定メールなら 'recovery'）。
// supabase-js は URL の # 以降を読み取った後に消すので、クライアントを作る前に控えておく。
const redirectHash = new URLSearchParams(location.hash.slice(1));
const redirectQuery = new URLSearchParams(location.search);
export const authRedirectType = redirectHash.get('type');

// リンクが無効・期限切れのときは、error・error_code が付いて戻ってくる
export const authRedirectError =
    redirectHash.get('error_code') ??
    redirectHash.get('error') ??
    redirectQuery.get('error_code') ??
    redirectQuery.get('error');

export const supabase = url && anonKey ? createClient(url, anonKey) : null;
