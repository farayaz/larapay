<?php

namespace Farayaz\Larapay\Data;

final readonly class Category
{
    public function __construct(public int|string $id, public string $name) {}
}
