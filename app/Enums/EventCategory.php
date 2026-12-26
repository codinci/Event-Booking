<?php

namespace App\Enums;

enum EventCategory: string
{
    case Music = 'music';
    case Arts = 'arts';
    case Business = 'business';
    case Technology = 'technology';
    case Food = 'food';
    case Sports = 'sports';
    case Community = 'community';
    case Education = 'education';

    public function label(): string
    {
        return match ($this) {
            self::Music => 'Music',
            self::Arts => 'Arts & culture',
            self::Business => 'Business',
            self::Technology => 'Technology',
            self::Food => 'Food & drink',
            self::Sports => 'Sports & fitness',
            self::Community => 'Community',
            self::Education => 'Classes & workshops',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $category) => ['value' => $category->value, 'label' => $category->label()], self::cases());
    }
}
