<?php

namespace App\Services\Publishing;

use RuntimeException;

/** No es un fallo: la red todavía procesa el video y se vuelve a consultar en un minuto. */
class StillProcessingException extends RuntimeException {}
