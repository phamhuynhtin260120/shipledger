<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('shipments:sync')->dailyAt('05:00')->timezone('Asia/Ho_Chi_Minh');
Schedule::command('cases:scan')->dailyAt('06:00')->timezone('Asia/Ho_Chi_Minh');
