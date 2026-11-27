<?php

/**
 * Serves the app over real HTTP for tests that need concurrent requests (Laravel's in-process test
 * client handles one request at a time, so it can never reproduce a race). Starts PHP's built-in
 * server with several workers against a file-based SQLite database that the test also reads.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

trait ServesApp
{
    private ?Process $server = null;

    /**
     * Points the test at a fresh SQLite file and starts the server on a free port.
     *
     * @return string The app's base URL, e.g. http://127.0.0.1:54321.
     */
    protected function serveApp(): string
    {
        $database = database_path('chaos.sqlite');
        file_put_contents($database, '');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true]);

        $port = $this->freePort();
        $this->server = new Process(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            public_path(),
            [
                'PHP_CLI_SERVER_WORKERS' => '4', // concurrent requests, like a real web server
                'APP_ENV' => 'local',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $database,
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'STRIPE_WEBHOOK_SECRET' => (string) config('services.stripe.webhook_secret'),
            ],
        );
        $this->server->disableOutput(); // the server's request log isn't needed, and pipes would keep workers attached
        $this->server->start();

        $url = "http://127.0.0.1:{$port}";
        for ($i = 0; $i < 50; $i++) {
            if (@file_get_contents("{$url}/up") !== false) {
                $this->warmWorkers($url);

                return $url;
            }
            usleep(100_000);
        }
        $this->fail("The app didn't start on {$url}.");
    }

    /**
     * Stops the server and its workers after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->server?->isRunning()) {
            // With PHP_CLI_SERVER_WORKERS the server forks workers that outlive their parent; stop them first.
            (new Process(['pkill', '-TERM', '-P', (string) $this->server->getPid()]))->run();
            $this->server->stop(1);
        }
        $this->server = null;
        parent::tearDown();
    }

    /**
     * Boots Laravel in every worker with a few rounds of concurrent requests, so the first real
     * deliveries don't land on a worker that is still cold (which would serialise them).
     *
     * @param  string  $url  The app's base URL.
     * @return void
     */
    private function warmWorkers(string $url): void
    {
        for ($round = 0; $round < 3; $round++) {
            $multi = curl_multi_init();
            $handles = [];
            for ($i = 0; $i < 8; $i++) {
                $ch = curl_init("{$url}/up");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_multi_add_handle($multi, $ch);
                $handles[] = $ch;
            }
            do {
                curl_multi_exec($multi, $running);
                curl_multi_select($multi);
            } while ($running);
            foreach ($handles as $ch) {
                curl_multi_remove_handle($multi, $ch);
            }
            curl_multi_close($multi);
        }
    }

    /**
     * Asks the OS for an unused port.
     *
     * @return int The port.
     */
    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }
}
