<?php

use Illuminate\Support\Facades\Schedule;

// Finds payments whose webhook never arrived.
Schedule::command('razorpay:reconcile')->everyFifteenMinutes()->withoutOverlapping();
