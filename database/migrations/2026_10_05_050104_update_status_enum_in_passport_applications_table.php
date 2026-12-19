<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Using raw SQL to alter the enum definition safely in MySQL
        DB::statement("ALTER TABLE passport_applications MODIFY COLUMN status ENUM('pending', 'ongoing', 'action_required', 'approved') DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE passport_applications MODIFY COLUMN status ENUM('pending', 'action_required', 'approved') DEFAULT 'pending'");
    }
};
