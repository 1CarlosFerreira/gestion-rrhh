<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('motivos_ausencia', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 80)->unique();
            $table->string('nombre', 150);
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->index(['orden', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('motivos_ausencia');
    }
};
