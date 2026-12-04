<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown by CopyCirculation when the requested copy (or every copy) is off the shelf. Its message is safe to show patrons. */
class CopyUnavailableException extends RuntimeException
{
}
