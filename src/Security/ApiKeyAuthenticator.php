<?php

namespace App\Security;

use App\Entity\Merchant;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Laravel equivalent: an auth middleware/guard that reads a header and sets
 * auth()->user(). Here Symfony Security does the same and controllers get the
 * Merchant via #[CurrentUser].
 *
 * The merchant is resolved ONLY from the API key. Nothing in the URL or body
 * can select a merchant, which is the foundation of merchant isolation.
 */
final class ApiKeyAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const HEADER = 'X-API-Key';

    public function supports(Request $request): ?bool
    {
        // Every request behind the /api firewall must authenticate.
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $apiKey = trim((string) $request->headers->get(self::HEADER, ''));

        if ('' === $apiKey) {
            throw new CustomUserMessageAuthenticationException('Missing API key.');
        }

        // The user provider (security.yaml) loads the Merchant by api_key_hash.
        return new SelfValidatingPassport(new UserBadge(Merchant::hashApiKey($apiKey)));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // Continue to the controller.
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // "Missing" is reported for usability; any other failure is a generic
        // "Invalid API key." so we never reveal anything about stored keys.
        $message = $exception instanceof CustomUserMessageAuthenticationException
            ? $exception->getMessageKey()
            : 'Invalid API key.';

        return self::unauthorized($message);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return self::unauthorized('Authentication required.');
    }

    private static function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse(
            ['error' => ['status' => 401, 'message' => $message]],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => self::HEADER]
        );
    }
}
