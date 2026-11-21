<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Safe to run more than once: it skips the change when the column is
     * already there, so re-running sso:install never touches existing data.
     */
    public function up(): void
    {
        $table = $this->usersTable();

        if (Schema::hasColumn($table, 'sso_id')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->string('sso_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        $table = $this->usersTable();

        if (! Schema::hasColumn($table, 'sso_id')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->dropUnique(['sso_id']);
            $table->dropColumn('sso_id');
        });
    }

    private function usersTable(): string
    {
        $model = config('sso.user_model', 'App\Models\User');

        return class_exists($model) && is_subclass_of($model, Model::class)
            ? (new $model)->getTable()
            : 'users';
    }
};
