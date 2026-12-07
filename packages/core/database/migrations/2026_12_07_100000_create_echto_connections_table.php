<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Formularschutz Echto je Site: Adresse des Prüfdienstes, öffentlicher Site-Schlüssel (steht im Widget) und das
     * Secret für `POST /v1/verify`, verschlüsselt mit dem APP_KEY (Text, weil der Chiffretext länger ist als das Secret).
     */
    public function up(): void
    {
        Schema::create('echto_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->string('endpoint', 200);
            $table->string('site_key', 80);
            $table->text('secret');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('echto_connections');
    }
};
