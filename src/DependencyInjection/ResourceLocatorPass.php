<?php

namespace Snorky22\ApiForge\DependencyInjection;

use Snorky22\ApiForge\Command\CallCommand;
use Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor;
use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Symfony\Component\DependencyInjection\Argument\ArgumentInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Gives the API resources (tag api_forge.resource) to api-forge:call, except those depending on a service that does
 * not exist (e.g. a scoped client not declared yet): kept, they would stop the container from compiling, while an
 * unused service is otherwise removed silently. Those are given with the missing service, to be said.
 *
 * Also gives, for each resource, the environment variables its scoped client authenticates with (auth_bearer, auth_basic,
 * credential headers) and their defaults, so that api-forge:call can say a key is missing instead of sending a request
 * doomed to a 401. A variable read as `%env(api_key:NAME)%` (see ApiKeyEnvVarProcessor) is given as "api_key:NAME": the
 * command also asks the ApiKeyProviderInterface service of the application, which the pass gives it when there is one.
 *
 * Runs before the removing passes, when the autowired arguments are references.
 */
final class ResourceLocatorPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(CallCommand::class)) {
            return;
        }

        $available = $missing = $credentials = [];
        foreach (array_keys($container->findTaggedServiceIds('api_forge.resource')) as $id) {
            $definition = $container->getDefinition($id);
            if ($definition->isAbstract()) {
                continue;
            }
            if (null !== $absent = self::missingService($container, $definition)) {
                $missing[$id] = $absent;
            } else {
                $available[$id] = new Reference($id);
                if ([] !== $variables = self::credentials($container, $definition)) {
                    $credentials[$id] = $variables;
                }
            }
        }

        // By position: the named arguments are resolved before this pass
        $container->getDefinition(CallCommand::class)
            ->replaceArgument(0, ServiceLocatorTagPass::register($container, $available))
            ->replaceArgument(2, $missing)
            ->replaceArgument(3, $credentials);
        // Not by position: the bundle's definition has no placeholder for it
        $container->getDefinition(CallCommand::class)
            ->setArgument(4, new Reference(ApiKeyProviderInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE));
    }

    /**
     * The environment variables the scoped clients a definition uses authenticate with, with their default (what the
     * "env(NAME)" parameter says, "" when it declares none). Only the plain "%env(NAME)%", "%env(string:NAME)%" and
     * "%env(api_key:NAME)%" are read (the last one is given as "api_key:NAME"): others (secret:, file:, json:…) cannot be
     * checked from the environment.
     *
     * @return array<string, string> name => default
     */
    private static function credentials(ContainerBuilder $container, Definition $definition): array
    {
        $variables = [];
        // The client is wrapped (UriTemplateHttpClient around ScopingHttpClient, "<id>.scoping"): the services are followed
        $queue = self::references($definition);
        for ($seen = []; null !== $id = array_shift($queue);) {
            if (isset($seen[$id]) || !$container->hasDefinition($id) && !$container->hasAlias($id)) {
                continue;
            }
            $seen[$id] = true;
            $client = $container->findDefinition($id);
            array_push($queue, ...self::references($client));
            foreach (self::credentialValues($client->getArguments()) as $value) {
                // The container has replaced "%env(NAME)%" with a placeholder
                if (preg_match_all('/%env\(((?:string:|'.ApiKeyEnvVarProcessor::PREFIX.':)?)([A-Za-z_][A-Za-z0-9_]*)\)%/', (string) $container->resolveEnvPlaceholders($value), $matches, \PREG_SET_ORDER)) {
                    foreach ($matches as [, $prefix, $name]) {
                        // The raw default: getParameter() would give a placeholder for a variable in use
                        $default = $container->getParameterBag()->all()['env('.$name.')'] ?? '';
                        $variables[ApiKeyEnvVarProcessor::PREFIX.':' === $prefix ? $prefix.$name : $name] = \is_scalar($default) && !str_contains((string) $default, '%') ? (string) $default : 'set';
                    }
                }
            }
        }

        return $variables;
    }

    /**
     * The services a value of a definition refers to.
     *
     * @return list<string>
     */
    private static function references(mixed $value): array
    {
        if ($value instanceof Reference) {
            return [(string) $value];
        }
        if ($value instanceof Definition) {
            $value = [$value->getArguments(), $value->getProperties(), array_column($value->getMethodCalls(), 1)];
        } elseif ($value instanceof ArgumentInterface) {
            $value = $value->getValues();
        }

        $references = [];
        foreach (\is_array($value) ? $value : [] as $item) {
            array_push($references, ...self::references($item));
        }

        return $references;
    }

    /**
     * The strings under the authentication options of a scoped client's arguments (auth_bearer, auth_basic) and under
     * its headers that carry a credential (Authorization, X-Api-Key…).
     *
     * @return list<string>
     */
    private static function credentialValues(mixed $value, bool $credential = false): array
    {
        if (\is_string($value)) {
            return $credential ? [$value] : [];
        }
        if (!\is_array($value)) {
            return [];
        }
        $found = [];
        foreach ($value as $key => $item) {
            $isCredential = $credential || \in_array($key, ['auth_bearer', 'auth_basic'], true) || \is_string($key) && 1 === preg_match('/auth|key|token|secret/i', $key) && \is_string($item);
            $found = [...$found, ...self::credentialValues($item, $isCredential)];
        }

        return $found;
    }

    /**
     * The first service a value of a definition (arguments, properties, method calls, nested definitions) needs that
     * does not exist, or null.
     */
    private static function missingService(ContainerBuilder $container, mixed $value): ?string
    {
        if ($value instanceof Reference) {
            return ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE === $value->getInvalidBehavior() && !$container->has((string) $value) ? (string) $value : null;
        }
        if ($value instanceof Definition) {
            $value = [$value->getArguments(), $value->getProperties(), array_column($value->getMethodCalls(), 1)];
        } elseif ($value instanceof ArgumentInterface) {
            $value = $value->getValues();
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (null !== $missing = self::missingService($container, $item)) {
                    return $missing;
                }
            }
        }

        return null;
    }
}
