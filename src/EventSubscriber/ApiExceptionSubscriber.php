<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns every error under /api into one consistent JSON shape:
 *   {"error": {"status": 422, "message": "...", "violations": [...]}}
 * Unexpected errors return a generic 500 without leaking internals.
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 0]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $error = [
            'status' => $status,
            'message' => $status >= 500 ? 'Internal server error.' : $exception->getMessage(),
        ];

        // #[MapRequestPayload] wraps validation errors in an HTTP 422 exception.
        $previous = $exception->getPrevious();
        if ($previous instanceof ValidationFailedException) {
            $error['message'] = 'Validation failed.';
            $error['violations'] = self::violations($previous->getViolations());
        }

        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $event->setResponse(new JsonResponse(['error' => $error], $status, $headers));
    }

    /** @return list<array{field: string, message: string}> */
    private static function violations(ConstraintViolationListInterface $list): array
    {
        $out = [];
        foreach ($list as $violation) {
            $out[] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $out;
    }
}
