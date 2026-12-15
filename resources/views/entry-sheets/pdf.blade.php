<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<style>
    @font-face {
        font-family: 'IPAexMincho';
        src: url('{{ resource_path('fonts/ipaexm.ttf') }}') format('truetype');
        font-weight: normal;
        font-style: normal;
    }
    @font-face {
        font-family: 'IPAexMincho';
        src: url('{{ resource_path('fonts/ipaexm.ttf') }}') format('truetype');
        font-weight: bold;
        font-style: normal;
    }
    @page {
        size: A4 portrait;
        margin: 15mm;
    }
    body {
        font-family: 'IPAexMincho', serif;
        font-size: 10.5pt;
        line-height: 1.6;
        color: #000;
    }
    /* dompdf は空白のない日本語の文を折り返さないため、文字単位で折る。
       dompdf は word-break を子要素へ継承しないので、本文の要素ごとに指定する */
    .company-name {
        word-break: break-all;
    }
    .question-text {
        word-break: break-all;
    }
    .header {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 3mm;
    }
    .header td {
        vertical-align: bottom;
    }
    .doc-title {
        font-size: 18pt;
        font-weight: bold;
        text-align: center;
    }
    .header-side {
        width: 45mm;
        font-size: 9pt;
        text-align: right;
    }
    .company-name {
        font-size: 10.5pt;
        margin-bottom: 4mm;
    }
    /* 個人情報の欄。値は出さず、空欄の記入欄だけを置く */
    .profile {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 7mm;
    }
    .profile th,
    .profile td {
        border: 0.3mm solid #000;
        height: 8mm;
        padding: 0 2mm;
    }
    .profile th {
        width: 28mm;
        background-color: #e5e5e5;
        font-weight: normal;
        text-align: center;
    }
    .profile .tall {
        height: 16mm;
    }
    /* 学歴・資格はマイページの内容を1件1行で出す（帳票 5.1）。行が多いときは欄が伸びる。
       行の間に細い線を引くため、余白は欄ではなく行に付ける */
    .profile .profile-lines {
        padding: 0;
        vertical-align: top;
    }
    .profile-line {
        padding: 1mm 2mm;
        border-bottom: 0.2mm solid #999;
        word-break: break-all;
    }
    .profile-line.last {
        border-bottom: none;
    }
    .question {
        margin-bottom: 6mm;
        page-break-inside: avoid;
    }
    .question-head {
        width: 100%;
        border-collapse: collapse;
        background-color: #e5e5e5;
        border: 0.3mm solid #000;
    }
    .question-head td {
        padding: 1mm 2mm;
        vertical-align: top;
    }
    .question-text {
        font-size: 12pt;
        font-weight: bold;
    }
    .char-count {
        width: 30mm;
        font-size: 9pt;
        text-align: right;
        white-space: nowrap;
    }
    /* 回答。行の高さと同じ間隔の罫線を背景の画像で引く。
       画像は 24px（96dpi で 18pt）。dompdf は行の高さにフォントの高さの比（IPAex明朝で 1.1）を
       掛けるため、16.36pt を指定して、実際の行の間隔を 18pt にそろえる */
    .answer {
        word-break: break-all;
        overflow-wrap: break-word;
        border: 0.3mm solid #000;
        border-top: none;
        padding: 0 2mm;
        line-height: 16.36pt;
        min-height: 90pt;
        background-image: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAQAAAAYCAYAAADd5VyeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFUlEQVQYlWNgGAWDADDOnDnzP7IAACmBAswgEy9kAAAAAElFTkSuQmCC');
        background-repeat: repeat;
    }
</style>
</head>
<body>
<table class="header">
    <tr>
        <td class="header-side"></td>
        <td class="doc-title">エントリーシート</td>
        <td class="header-side">作成日：{{ now()->format('Y年n月j日') }}</td>
    </tr>
</table>
<div class="company-name">{{ $entrySheet->company->company_name }}</div>

<table class="profile">
    <tr>
        <th>ふりがな</th>
        <td colspan="3"></td>
    </tr>
    <tr>
        <th class="tall">氏名</th>
        <td colspan="3" class="tall"></td>
    </tr>
    <tr>
        <th>生年月日</th>
        <td></td>
        <th>性別</th>
        <td></td>
    </tr>
    <tr>
        <th>住所</th>
        <td colspan="3"></td>
    </tr>
    <tr>
        <th>電話番号</th>
        <td></td>
        <th>メールアドレス</th>
        <td></td>
    </tr>
    <tr>
        <th class="tall">学歴</th>
        <td colspan="3" class="tall profile-lines">@foreach ($educationLines as $line)<div class="profile-line{{ $loop->last ? ' last' : '' }}">{{ $line }}</div>@endforeach</td>
    </tr>
    <tr>
        <th class="tall">資格</th>
        <td colspan="3" class="tall profile-lines">@foreach ($qualificationLines as $line)<div class="profile-line{{ $loop->last ? ' last' : '' }}">{{ $line }}</div>@endforeach</td>
    </tr>
</table>

@foreach ($entrySheet->answers as $answer)
<div class="question">
    <table class="question-head">
        <tr>
            <td class="question-text">{{ $answer->question }}</td>
            <td class="char-count">{{ mb_strlen($answer->answer ?? '') }} / {{ $answer->max_chars }}文字</td>
        </tr>
    </table>
    <div class="answer">{!! nl2br(e($answer->answer ?? '')) !!}</div>
</div>
@endforeach
</body>
</html>
