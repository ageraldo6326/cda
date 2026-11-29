<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('stay_villa_assignments');
        Schema::dropIfExists('stays');
        Schema::dropIfExists('lodging_request_participants');
        Schema::dropIfExists('lodging_request_group_quotas');
        Schema::dropIfExists('lodging_requests');
        Schema::dropIfExists('villas');
        Schema::dropIfExists('lodgings');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('La eliminación del circuito antiguo de reservas y alojamientos no puede revertirse sin restaurar una copia de seguridad.');
    }
};
