<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Function-style (Pest) tests in Feature/ get the Laravel TestCase and a fresh database.
| Unit tests stay framework-free (the game rules engine must not need Laravel).
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
