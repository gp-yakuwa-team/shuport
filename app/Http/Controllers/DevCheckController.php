<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * DB 疎通確認（開発用。旧トップの確認画面）。
 * route:cache に対応するため、クロージャではなくコントローラで受ける。
 */
class DevCheckController extends Controller
{
    public function __invoke(): View
    {
        $dbConnected = false;
        $dbName = '';

        try {
            // Supabase(DB) への疎通確認
            DB::connection()->getPdo();
            $dbConnected = true;
            $dbName = DB::connection()->getDatabaseName();
        } catch (Exception) {
            $dbConnected = false;
        }

        return view('welcome', [
            'dbConnected' => $dbConnected,
            'dbName' => $dbName,
        ]);
    }
}
