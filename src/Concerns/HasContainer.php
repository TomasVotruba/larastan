<?php

declare(strict_types=1);

namespace Larastan\Larastan\Concerns;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Throwable;

/** @internal */
trait HasContainer
{
    protected ContainerContract|null $container = null;

    public function setContainer(ContainerContract $container): void
    {
        $this->container = $container;
    }

    /**
     * Returns the current broker.
     */
    public function getContainer(): ContainerContract
    {
        return $this->container ?? Container::getInstance();
    }

    /**
     * Resolve the given type from the container.
     *
     * @return ($abstract is 'config' ? ConfigRepository|null : ($abstract is class-string<T> ? T|null : mixed))
     *
     * @template T of object
     */
    public function resolve(string $abstract): mixed
    {
        try {
            $concrete = $this->getContainer()->make($abstract);
        } catch (Throwable) {
            return null;
        }

        return $concrete;
    }
}
