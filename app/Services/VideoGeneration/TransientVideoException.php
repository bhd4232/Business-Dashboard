<?php

namespace App\Services\VideoGeneration;

/**
 * A provider could not be asked right now (network failure, HTTP 429 or 5xx)
 * while checking on a video it already accepted. The video may still finish,
 * so GenerateVideoJob tries again until the deadline instead of failing it.
 */
class TransientVideoException extends VideoGenerationException {}
