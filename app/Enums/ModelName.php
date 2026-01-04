<?php

declare(strict_types=1);

namespace App\Enums;

use Prism\Prism\Enums\Provider;

enum ModelName: string
{
    case GPT_OSS_LATEST = 'gpt-oss:latest';
    case GEMMA3_12B = 'gemma3:12b';
    case QWEN25_CODER_14B = 'qwen2.5-coder:14b';
    case QWEN25_CODER_7B = 'qwen2.5-coder:7b';

    /**
     * @return array{id: string, name: string, description: string, provider: string}[]
     */
    public static function getAvailableModels(): array
    {
        return array_map(
            fn(ModelName $model): array => $model->toArray(),
            self::cases()
        );
    }

    public function getName(): string
    {
        return match ($this) {
            self::GPT_OSS_LATEST => 'GPT-OSS Latest',
            self::GEMMA3_12B => 'GEMMA3 12b',
            default => $this->value,
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::GPT_OSS_LATEST => 'Cheapest model, best for smarter tasks',
            self::GEMMA3_12B => 'Cheapest model, best for simpler tasks',
            default => $this->value,
        };
    }

    public function getProvider(): Provider
    {
        return Provider::Ollama;
        return match ($this) {
            self::GPT_OSS_LATEST, self::GEMMA3_12B => Provider::Ollama
        };
    }

    /**
     * @return array{id: string, name: string, description: string, provider: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->value,
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'provider' => $this->getProvider()->value,
        ];
    }
}
