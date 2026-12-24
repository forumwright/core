<?php

namespace Forumwright\Mail;

/** The few lookups the inbox check needs. Tests hand in their own records. */
class Dns
{
    /** @return list<string> */
    public function txt(string $name): array
    {
        return array_map(fn (array $r) => (string) ($r['txt'] ?? ''), $this->ask($name, DNS_TXT));
    }

    /** @return list<string> every IPv4 and IPv6 address, following CNAMEs */
    public function ips(string $name): array
    {
        if (filter_var($name, FILTER_VALIDATE_IP)) {
            return [$name];
        }

        return array_values(array_filter(array_map(fn (array $r) => (string) ($r['ip'] ?? $r['ipv6'] ?? ''), [...$this->ask($name, DNS_A), ...$this->ask($name, DNS_AAAA)])));
    }

    /** @return list<string> */
    public function mx(string $name): array
    {
        return array_map(fn (array $r) => (string) ($r['target'] ?? ''), $this->ask($name, DNS_MX));
    }

    public function exists(string $name): bool
    {
        return $this->ask($name, DNS_NS) !== [] || $this->ask($name, DNS_SOA) !== [] || $this->ask($name, DNS_MX) !== [] || $this->ask($name, DNS_A) !== [];
    }

    /** @return list<array<string, mixed>> */
    protected function ask(string $name, int $type): array
    {
        if (! function_exists('dns_get_record') || $name === '' || strlen($name) > 253) {
            return [];
        }

        return @dns_get_record($name, $type) ?: [];
    }
}
