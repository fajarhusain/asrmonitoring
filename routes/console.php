<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('close-shift:remind')->everyTenMinutes()->withoutOverlapping();
Schedule::command('close-shift:check-due')->dailyAt('00:10')->withoutOverlapping();
