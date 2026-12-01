{{-- M3 タスクの登録・編集モーダル（詳細設計書 第4章）。
     登録 API-33、変更 API-34。処理は resources/js/screens/modals/task-form.js。
     タスクの削除は「作らない」決定のため、削除ボタンは置かない（API-42）。 --}}
<div id="modal-task-form" hidden>
    <h2>タスク</h2>
    <p id="task-form-error" hidden></p>
    <form id="task-form">
        <div>
            <label for="task-title">タイトル</label>
            <input id="task-title" name="title" type="text" maxlength="50" required>
        </div>
        <div>
            <label for="task-due-date">期限</label>
            <input id="task-due-date" name="due_date" type="date" required>
        </div>
        <div>
            <label for="task-company">企業（任意）</label>
            <select id="task-company" name="company_id">
                <option value="">企業に紐づけない</option>
            </select>
        </div>
        <button type="submit">保存する</button>
        <button type="button" data-close>閉じる</button>
    </form>
</div>
