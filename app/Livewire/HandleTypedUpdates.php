<?php

namespace App\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Form;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use Livewire\WithPagination;
use ReflectionNamedType;
use ReflectionObject;

class HandleTypedUpdates extends HandleComponents
{
    protected function updateProperties($component, $updates, $data, $context)
    {
        // Check each path against the state left by earlier updates in this batch.
        parent::updateProperties($component, $this->compatibleUpdates($component, $updates), $data, $context);
    }

    private function compatibleUpdates(object $component, array $updates): iterable
    {
        foreach ($updates as $path => $value) {
            if (! $this->isIncompatible($component, $path, $value)) {
                yield $path => $value;
            }
        }
    }

    protected function recursivelySetValue($baseProperty, $target, $leafValue, $segments, $index = 0, $context = null)
    {
        return parent::recursivelySetValue($baseProperty, $target ?? [], $leafValue, $segments, $index, $context);
    }

    private function isIncompatible(array|object $target, string $path, mixed $value): bool
    {
        [$name, $rest] = array_pad(explode('.', $path, 2), 2, null);

        if (is_array($target)) {
            return $rest !== null && $this->cannotDescend($target[$name] ?? null, $rest, $value);
        }

        $reflection = new ReflectionObject($target);

        if (! $reflection->hasProperty($name)) {
            return false;
        }

        $property = $reflection->getProperty($name);

        if (! $property->isPublic() || $property->isStatic() || $property->isReadOnly() || $property->getAttributes(Locked::class)) {
            return false;
        }

        $type = $property->getType();

        if ($rest !== null) {
            if ($type instanceof ReflectionNamedType && in_array($type->getName(), ['int', 'float', 'bool', 'string'], true)) {
                return true;
            }

            $child = $property->isInitialized($target) ? $property->getValue($target) : null;

            return $this->cannotDescend($child, $rest, $value);
        }

        if ($name === 'paginators' && in_array(WithPagination::class, class_uses_recursive($target), true)) {
            return ! is_array($value);
        }

        return $type instanceof ReflectionNamedType && ! self::acceptsValue($type, $value);
    }

    private function cannotDescend(mixed $child, string $path, mixed $value): bool
    {
        return is_scalar($child)
            || ((is_array($child) || $child instanceof Form) && $this->isIncompatible($child, $path, $value));
    }

    public static function acceptsValue(ReflectionNamedType $type, mixed $value): bool
    {
        if ($value === null) {
            return $type->allowsNull() || ! in_array($type->getName(), ['array', 'bool', 'float', 'int', 'string'], true);
        }

        return match ($type->getName()) {
            'array' => is_array($value),
            'bool', 'string' => is_scalar($value),
            'float' => is_numeric($value) || is_bool($value) || ($value === '' && $type->allowsNull()),
            'int' => is_bool($value) || self::fitsInteger($value) || ($value === '' && $type->allowsNull()),
            default => true,
        };
    }

    private static function fitsInteger(mixed $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        $number = $value + 0;

        return is_int($number) || ($number >= PHP_INT_MIN && $number < -(float) PHP_INT_MIN);
    }
}
