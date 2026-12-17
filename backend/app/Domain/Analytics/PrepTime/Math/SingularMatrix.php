<?php

namespace App\Domain\Analytics\PrepTime\Math;

use RuntimeException;

/** The linear system has no unique solution (a pivot vanished). */
final class SingularMatrix extends RuntimeException {}
