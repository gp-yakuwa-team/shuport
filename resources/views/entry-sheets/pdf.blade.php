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
    .es-title {
        word-break: break-all;
    }
    .question-text {
        word-break: break-all;
    }
    .title-area {
        width: 100%;
        margin-bottom: 8mm;
    }
    .title-area table {
        width: 100%;
        border-collapse: collapse;
    }
    .company-name {
        font-size: 14pt;
        font-weight: bold;
    }
    .es-title {
        font-size: 12pt;
        margin-top: 2mm;
    }
    .name-box {
        width: 55mm;
        height: 14mm;
        border: 0.4mm solid #000;
        vertical-align: top;
    }
    .question {
        margin-bottom: 7mm;
        page-break-inside: avoid;
    }
    .question-text {
        font-size: 12pt;
        font-weight: bold;
        border-bottom: 0.3mm solid #000;
        padding-bottom: 1mm;
        margin-bottom: 2mm;
    }
    .answer {
        word-break: break-all;
        overflow-wrap: break-word;
    }
</style>
</head>
<body>
<div class="title-area">
    <table>
        <tr>
            <td>
                <div class="company-name">{{ $entrySheet->company->company_name }}</div>
                <div class="es-title">{{ $entrySheet->title }}</div>
            </td>
            <td class="name-box"></td>
        </tr>
    </table>
</div>

@foreach ($entrySheet->answers as $answer)
<div class="question">
    <div class="question-text">{{ $answer->question }}</div>
    <div class="answer">{!! nl2br(e($answer->answer ?? '')) !!}</div>
</div>
@endforeach
</body>
</html>
