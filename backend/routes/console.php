<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tasks:send-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired --hours=24')->daily();
