<?php

namespace App\Http\Controllers;

use App\Actions\PurgeDemoData;
use App\Actions\RecordAuditLog;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Http\RedirectResponse;

final class DemoDataController extends Controller
{
    public function store(DemoDataSeeder $demoDataSeeder, RecordAuditLog $audit): RedirectResponse
    {
        $demoDataSeeder->run();
        $audit->record(event: 'demo_data_loaded', actor: request()->user());

        return back()->with('status', 'Los datos de demostración están listos. Las cuentas de usuario no fueron modificadas.');
    }

    public function destroy(PurgeDemoData $purgeDemoData, RecordAuditLog $audit): RedirectResponse
    {
        $deleted = $purgeDemoData->execute();
        $audit->record(event: 'demo_data_purged', actor: request()->user(), metadata: $deleted);

        return back()->with('status', 'Los datos de demostración fueron eliminados. Los usuarios administrativos se conservaron.');
    }
}
