<?php

use Tests\TestCase;

/*
| Feature and Unit tests boot the full Laravel app. Tests that need the
| database opt in with `uses(RefreshDatabase::class)` in their own file.
*/
pest()->extend(TestCase::class)->in('Feature', 'Unit');
