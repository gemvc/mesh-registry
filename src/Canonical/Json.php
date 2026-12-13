<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Canonical;

final class Json
{
    /**
     * @param array<mixed> $payload
     */
    public static function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function object(string $json): array
    {
        $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new \InvalidArgumentException('Registry document must be a JSON object.');
        }
        $object = [];
        foreach ($decoded as $name => $value) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException('Registry document must be a JSON object.');
            }
            $object[$name] = $value;
        }

        return $object;
    }

    public static function stamp(\DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
