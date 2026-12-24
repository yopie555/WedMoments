<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('wedmoments:cleanup-expired')->hourly();
