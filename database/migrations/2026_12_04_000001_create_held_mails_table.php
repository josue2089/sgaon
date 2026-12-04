<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #616: correos guardados mientras el envío está en pausa. `mail:resume` los vuelve a poner en cola. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('held_mails')) {
            return;
        }

        Schema::create('held_mails', function (Blueprint $table) {
            $table->id();
            $table->string('mailable');
            $table->json('recipients');
            $table->longText('payload');
            $table->timestamp('released_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_mails');
    }
};
