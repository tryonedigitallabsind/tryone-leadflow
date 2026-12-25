<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('leadflow:reminders')->everyMinute()->withoutOverlapping(5);
