<?php

namespace App\Livewire\Attributes;

use App\Livewire\HandleTypedUpdates;
use Attribute;
use Livewire\Attributes\Url;
use ReflectionNamedType;
use ReflectionProperty;

#[Attribute]
class TypedUrl extends Url
{
    public function setValue($value, ?bool $nullable = false)
    {
        $type = (new ReflectionProperty($this->getSubTarget() ?? $this->getComponent(), $this->getSubName() ?? $this->getName()))->getType();

        if (! $type instanceof ReflectionNamedType || ($value !== '' && HandleTypedUpdates::acceptsValue($type, $value))) {
            parent::setValue($value, $nullable);
        }
    }
}
