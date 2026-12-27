<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

/**
 * keeps the status and the header fields that `serve_request()` sends,
 * which a process of the command line never sends
 */
final class RecordingServer extends \WP_REST_Server
{
    public int $status = 200;

    /**
     * @var array<string, string>
     */
    public array $headers = [];

    /**
     * @param string $key
     * @param string $value
     */
    public function send_header($key, $value): void
    {
        $this->headers[strtolower($key)] = $value;
    }

    /**
     * @param string $key
     */
    public function remove_header($key): void
    {
        unset($this->headers[strtolower($key)]);
    }

    /**
     * @param int $code
     */
    protected function set_status($code): void
    {
        $this->status = $code;
    }
}
