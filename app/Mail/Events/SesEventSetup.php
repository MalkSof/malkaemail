<?php

namespace App\Mail\Events;

use App\Enums\ProviderType;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\SesClientFactory;
use App\Models\ProviderConnection;
use Aws\Exception\AwsException;
use Aws\Sns\SnsClient;

/**
 * Creates in the company's AWS account what is needed to learn about
 * deliveries, bounces and complaints: a configuration set in SES that publishes
 * to an SNS topic, that calls our address. Safe to repeat.
 */
class SesEventSetup
{
    public function __construct(private SesClientFactory $ses) {}

    /** @throws ProviderException */
    public function run(ProviderConnection $connection): void
    {
        abort_unless($connection->type === ProviderType::Ses, 404);

        if (parse_url(config()->string('app.url'), PHP_URL_SCHEME) !== 'https') {
            throw new ProviderException(__('Amazon can only report to a public address with https.'));
        }

        $settings = $connection->settings;
        $credentials = ['key' => $settings['key'], 'secret' => $settings['secret']];
        $name = 'malka-mail-'.substr($connection->webhook_token, 0, 12);

        try {
            $sns = $this->sns($settings['region'], $credentials);
            $topic = $sns->createTopic(['Name' => $name])['TopicArn'];
            [,, , $region, $account] = explode(':', $topic);
            $sns->setTopicAttributes(['TopicArn' => $topic, 'AttributeName' => 'Policy', 'AttributeValue' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [[
                    'Effect' => 'Allow',
                    'Principal' => ['Service' => 'ses.amazonaws.com'],
                    'Action' => 'sns:Publish',
                    'Resource' => $topic,
                    'Condition' => ['StringEquals' => [
                        'AWS:SourceAccount' => $account,
                        'AWS:SourceArn' => "arn:aws:ses:{$region}:{$account}:configuration-set/{$name}",
                    ]],
                ]],
            ], JSON_THROW_ON_ERROR)]);

            $ses = $this->ses->make($settings['region'], $credentials);
            $this->unlessExists(fn () => $ses->createConfigurationSet(['ConfigurationSetName' => $name]));
            $this->unlessExists(fn () => $ses->createConfigurationSetEventDestination([
                'ConfigurationSetName' => $name,
                'EventDestinationName' => 'malka-mail',
                'EventDestination' => [
                    'Enabled' => true,
                    'MatchingEventTypes' => ['DELIVERY', 'BOUNCE', 'COMPLAINT', 'REJECT'],
                    'SnsDestination' => ['TopicArn' => $topic],
                ],
            ]));

            // Saved before subscribing: the confirmation arrives in an instant.
            $connection->forceFill(['topic_arn' => $topic, 'configuration_set' => $name])->save();
            $sns->subscribe(['TopicArn' => $topic, 'Protocol' => 'https', 'Endpoint' => rtrim(config()->string('app.url'), '/').route('webhooks.ses', $connection->webhook_token, absolute: false)]);
        } catch (AwsException $e) {
            report($e);

            throw new ProviderException(__('Amazon did not allow it. Check that the credentials have the permissions listed in the documentation.'), previous: $e);
        }
    }

    /** @param array{key: string, secret: string} $credentials */
    protected function sns(string $region, array $credentials): SnsClient
    {
        return new SnsClient(['region' => $region, 'version' => 'latest', 'credentials' => $credentials, 'http' => ['connect_timeout' => 5, 'timeout' => 15]]);
    }

    private function unlessExists(callable $create): void
    {
        try {
            $create();
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() !== 'AlreadyExistsException') {
                throw $e;
            }
        }
    }
}
