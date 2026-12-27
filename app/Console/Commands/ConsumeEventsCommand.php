<?php

namespace App\Console\Commands;

use App\Mail\Events\SesEventHandler;
use Aws\Sqs\SqsClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Alternative to the webhook for the platform account: SES → SNS → SQS. Each
 * message is deleted after saving it; if saving fails, SQS delivers it again.
 */
class ConsumeEventsCommand extends Command
{
    protected $signature = 'malka:consume-events {--seconds=55 : How long to work}';

    protected $description = 'Read the Amazon SES events from the SQS queue';

    public function handle(SesEventHandler $events): int
    {
        $queue = config('malka.ses_queue_url');

        if (blank($queue)) {
            return self::SUCCESS;
        }

        $sqs = app(SqsClient::class);
        $end = now()->addSeconds((int) $this->option('seconds'));

        do {
            $messages = $sqs->receiveMessage(['QueueUrl' => $queue, 'MaxNumberOfMessages' => 10, 'WaitTimeSeconds' => 10])['Messages'] ?? [];

            foreach ($messages as $message) {
                try {
                    $body = json_decode($message['Body'], true);
                    // With "raw message delivery" the event comes without the SNS envelope.
                    $events->handle(isset($body['TopicArn'], $body['Message']) ? $body['Message'] : $message['Body'], null);
                    $sqs->deleteMessage(['QueueUrl' => $queue, 'ReceiptHandle' => $message['ReceiptHandle']]);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        } while (now()->lessThan($end));

        return self::SUCCESS;
    }
}
