<?php

declare(strict_types=1);

namespace Rebet\Http\Response;

use Rebet\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse as SymfonyStreamedResponse;

/**
 * Streamed Response Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class StreamedResponse extends SymfonyStreamedResponse implements Response
{
    use Respondable;

    /**
     * Create Streamed Response
     *
     * @param callable|null                            $callback function():void { streamd send content logic }
     * @param integer                                  $status   (default: 200)
     * @param array<string, string|array<int, string>> $headers  (default: [])
     */
    public function __construct(callable|null $callback = null, int $status = 200, array $headers = [])
    {
        parent::__construct($callback, $status, $headers);
    }
}
