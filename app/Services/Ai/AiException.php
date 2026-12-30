<?php

namespace App\Services\Ai;

use RuntimeException;

/** The AI gave no answer that can be used. The message is for administrators and has no key in it. */
class AiException extends RuntimeException {}
