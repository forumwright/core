<?php

namespace Forumwright\Mail;

use Illuminate\Mail\MailManager;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Laravel's mail manager, sending the way Admin → Email says. Nothing is written into the config, so
 * `config:cache` never bakes a setting in, and a queue worker picks a change up with its next job.
 */
final class Mailers extends MailManager
{
    public function getDefaultDriver()
    {
        return $this->setup()->chosen() ? 'forumwright' : parent::getDefaultDriver();
    }

    /** @return array<string, mixed> */
    protected function getConfig(string $name)
    {
        if ($name !== 'forumwright') {
            $config = parent::getConfig($name);

            // A mailer from a config file can have a sender of its own. With nothing there's no such mailer, and Laravel says so.
            return empty($config) ? $config : $config + ['from' => ['name' => $this->setup()->envSender()] + (array) config('mail.from')];
        }
        $setup = $this->setup()->current();

        return ['transport' => $setup['service'] === 'log' ? 'log' : 'forumwright', 'from' => ['address' => $setup['from_address'] ?: 'hello@example.com', 'name' => $setup['from_name']]];
    }

    /** @param array<string, mixed> $config */
    public function build($config)
    {
        $mailer = new Letters($config['name'] ?? 'ondemand', $this->app['view'], $this->createSymfonyTransport($config), $this->app['events']);
        if ($this->app->bound('queue')) {
            $mailer->setQueue($this->app['queue']);
        }

        return $mailer;
    }

    /** @param array<string, mixed> $config */
    public function createSymfonyTransport(array $config)
    {
        $transport = ($config['transport'] ?? '') === 'forumwright' ? $this->setup()->transport($this->setup()->open()) : parent::createSymfonyTransport($config);

        return in_array($config['transport'] ?? '', ['log', 'array', 'failover', 'roundrobin'], true) ? $transport : $this->watched($transport);
    }

    private function watched(TransportInterface $transport): TransportInterface
    {
        return new WatchedTransport($transport, $this->app->make(Delivery::class));
    }

    private function setup(): MailSetup
    {
        return $this->app->make(MailSetup::class);
    }
}
