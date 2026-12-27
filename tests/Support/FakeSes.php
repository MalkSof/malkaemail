<?php

namespace Tests\Support;

use App\Mail\Providers\SesClientFactory;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\SesV2\SesV2Client;
use GuzzleHttp\Psr7\Response;

/** Runs the real SDK, which validates parameters, without any network. */
class FakeSes extends SesClientFactory
{
    /** @var list<CommandInterface> */
    public array $commands = [];

    private MockHandler $handler;

    public static function install(): self
    {
        $fake = new self;
        $fake->handler = new MockHandler;

        return app()->instance(SesClientFactory::class, $fake);
    }

    /** @param array<string, mixed> $result */
    public function answer(array $result = []): self
    {
        $this->handler->append(function (CommandInterface $command) use ($result) {
            $this->commands[] = $command;

            return new Result($result);
        });

        return $this;
    }

    /** @param array<string, mixed> $context */
    public function fail(?string $code, ?int $status = 400, array $context = []): self
    {
        $this->handler->append(function (CommandInterface $command) use ($code, $status, $context) {
            $this->commands[] = $command;

            return new AwsException('error', $command, array_filter([
                'code' => $code,
                'response' => $status === null ? null : new Response($status),
                ...$context,
            ]), $context['exception'] ?? null);
        });

        return $this;
    }

    /** @return list<string> */
    public function operations(): array
    {
        return array_map(fn (CommandInterface $command) => $command->getName(), $this->commands);
    }

    public function make(string $region, ?array $credentials): SesV2Client
    {
        return new SesV2Client([
            'region' => $region,
            'version' => 'latest',
            'retries' => 0,
            'credentials' => $credentials ?? ['key' => 'test', 'secret' => 'test'],
            'handler' => $this->handler,
        ]);
    }
}
