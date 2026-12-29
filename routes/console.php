<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('invoices:expire')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('reconciliation:run')->dailyAt('02:00')->withoutOverlapping();
