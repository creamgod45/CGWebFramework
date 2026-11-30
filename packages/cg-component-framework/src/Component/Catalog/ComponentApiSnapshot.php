<?php

namespace Cg\ComponentFramework\Component\Catalog;

use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

final class ComponentApiSnapshot
{
    /** @return array<string, mixed> */
    public function generate(ComponentCatalog $catalog): array
    {
        $components = [];
        $types = [];

        foreach ($catalog->all() as $definition) {
            $reflection = new ReflectionClass($definition->componentClass());
            $methods = array_values(array_filter(
                $reflection->getMethods(ReflectionMethod::IS_PUBLIC),
                static fn (ReflectionMethod $method): bool => ! str_starts_with($method->getName(), '__'),
            ));
            usort($methods, static fn (ReflectionMethod $left, ReflectionMethod $right): int => $left->getName() <=> $right->getName());

            foreach ($methods as $method) {
                $declaringType = $method->getDeclaringClass()->getName();
                $types[$declaringType][$method->getName()] = $this->method($method);
            }

            $components[$definition->id()] = [
                ...$definition->toArray(),
                'parent' => ($parent = $reflection->getParentClass()) === false ? null : $parent->getName(),
                'interfaces' => $reflection->getInterfaceNames(),
                'view' => $reflection->getDefaultProperties()['view'] ?? null,
                'publicMethods' => array_map(
                    static fn (ReflectionMethod $method): string => $method->getName(),
                    $methods,
                ),
            ];
        }

        ksort($types);
        foreach ($types as &$methods) {
            ksort($methods);
            $methods = array_values($methods);
        }
        unset($methods);

        $payload = ['schema' => 1, 'components' => $components, 'types' => $types];

        return $payload + [
            'checksum' => hash('sha256', (string) json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            )),
        ];
    }

    /** @return array<string, mixed> */
    private function method(ReflectionMethod $method): array
    {
        return [
            'name' => $method->getName(),
            'static' => $method->isStatic(),
            'return' => $this->type($method->getReturnType()),
            'parameters' => array_map($this->parameter(...), $method->getParameters()),
        ];
    }

    /** @return array<string, mixed> */
    private function parameter(ReflectionParameter $parameter): array
    {
        $result = [
            'name' => $parameter->getName(),
            'type' => $this->type($parameter->getType()),
            'optional' => $parameter->isOptional(),
            'variadic' => $parameter->isVariadic(),
            'byReference' => $parameter->isPassedByReference(),
        ];

        if ($parameter->isDefaultValueAvailable()) {
            $result['default'] = $parameter->isDefaultValueConstant()
                ? ['constant' => $parameter->getDefaultValueConstantName()]
                : $parameter->getDefaultValue();
        }

        return $result;
    }

    private function type(?ReflectionType $type): ?string
    {
        if ($type === null) {
            return null;
        }

        if ($type instanceof ReflectionUnionType) {
            return implode('|', array_map($this->type(...), $type->getTypes()));
        }

        if ($type instanceof ReflectionIntersectionType) {
            return implode('&', array_map($this->type(...), $type->getTypes()));
        }

        /** @var ReflectionNamedType $type */
        $name = $type->getName();
        $neverPrefixed = ['mixed', 'null', 'void', 'never'];

        return ($type->allowsNull() && ! in_array($name, $neverPrefixed, true) ? '?' : '').$name;
    }
}
