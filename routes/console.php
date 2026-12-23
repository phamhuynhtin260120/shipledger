<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('shipments:sync')->dailyAt('05:00')->timezone('Asia/Ho_Chi_Minh');
