<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Xabbuh\XApi\Model\State;
use XApi\LrsBundle\DependencyInjection\Configuration;
use XApi\LrsBundle\EventListener\DocumentContentTypeListener;
use XApi\LrsBundle\Response\JsonResponse;
use XApi\LrsBundle\Response\MultipartResponse;
use XApi\LrsBundle\Response\StateDocumentResponse;
use XApi\LrsBundle\Service\DocumentContentTypeChecker;
use XApi\LrsBundle\Service\RequestMatcher;
use XApi\LrsBundle\Tests\App\TestingKernel;
use XApi\Repository\Api\ProfileRepositoryInterface;
use XApi\Repository\Api\StateRepositoryInterface;

final class DocumentContentTypeTest extends WebTestCase
{
    private const string ACTIVITY = 'https://example.org/activity';

    private const string AGENT = '{"objectType":"Agent","mbox":"mailto:a@example.org"}';

    private const string HTML = '<p>document</p>';

    private KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return TestingKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideDocumentResources')]
    public function testOtherContentTypesAreRefused(string $path, array $query): void
    {
        foreach (['PUT', 'POST'] as $method) {
            foreach (['text/html', 'image/svg+xml', 'text/plain, text/html'] as $contentType) {
                $this->request($method, $path, $query, self::HTML, $contentType);

                self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
            }
        }
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideDocumentResources')]
    public function testOtherContentTypesAreRefusedWithTheAlternateRequestSyntax(string $path, array $query): void
    {
        $this->client->request('POST', $path.'?method=PUT', [
            ...$query,
            'Content-Type'             => 'text/html',
            'X-Experience-API-Version' => '1.0.3',
            'content'                  => self::HTML,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideDocumentResources')]
    public function testAllowedContentTypesAreAccepted(string $path, array $query): void
    {
        foreach (['application/json; charset=utf-8', 'application/octet-stream', 'text/plain'] as $contentType) {
            $this->request('PUT', $path, $query, '{"page":4}', $contentType);

            self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        }
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function provideDocumentResources(): iterable
    {
        yield 'activity profile' => ['/activities/profile', ['activityId' => self::ACTIVITY, 'profileId' => 'p']];
        yield 'agent profile' => ['/agents/profile', ['agent' => self::AGENT, 'profileId' => 'p']];
        yield 'state' => ['/activities/state', ['activityId' => self::ACTIVITY, 'agent' => self::AGENT, 'stateId' => 's']];
    }

    public function testProfileWithAnotherContentTypeIsServedAsBinary(): void
    {
        $path = '/activities/profile';
        $query = ['activityId' => self::ACTIVITY, 'profileId' => 'p'];
        $this->request('PUT', $path, $query, self::HTML, 'text/plain');

        $repository = self::getContainer()->get(ProfileRepositoryInterface::class);
        $documents = new ReflectionProperty($repository, 'documents');
        $stored = $documents->getValue($repository);
        foreach ($stored as $resource => $profiles) {
            $document = $profiles['p'];
            $stored[$resource]['p'] = new ($document::class)($document->content, 'text/html', $document->updated);
        }
        $documents->setValue($repository, $stored);

        $this->request('GET', $path, $query);

        $this->assertDownload('application/octet-stream', self::HTML);
    }

    public function testStateWithAnotherContentTypeIsServedAsBinary(): void
    {
        $repository = $this->createStub(StateRepositoryInterface::class);
        $repository->method('findState')->willReturnCallback(static fn (State $state): State => new State(
            $state->getActivity(),
            $state->getAgent(),
            $state->getStateId(),
            $state->getRegistrationId(),
            self::HTML,
            'text/html'
        ));
        self::getContainer()->set(StateRepositoryInterface::class, $repository);

        $this->request('GET', '/activities/state', ['activityId' => self::ACTIVITY, 'agent' => self::AGENT, 'stateId' => 's']);

        $this->assertDownload('application/octet-stream', self::HTML);
    }

    public function testAllowedContentTypeIsKeptOnRead(): void
    {
        $query = ['activityId' => self::ACTIVITY, 'profileId' => 'p'];
        $this->request('PUT', '/activities/profile', $query, '{"page":4}', 'application/json');
        $this->request('GET', '/activities/profile', $query);

        $this->assertDownload('application/json', '{"page":4}');
    }

    public function testStatementAttachmentsAreServedAsADownload(): void
    {
        $response = $this->dispatchResponse(new MultipartResponse(new JsonResponse([])));

        self::assertSame('attachment', $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function testOtherResponsesAreNotChanged(): void
    {
        self::assertFalse($this->dispatchResponse(new JsonResponse([]))->headers->has('Content-Disposition'));
    }

    public function testContentTypesCanBeConfigured(): void
    {
        $response = $this->dispatchResponse(new StateDocumentResponse('x', contentType: 'image/png'), ['image/png']);

        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame('attachment', $response->headers->get('Content-Disposition'));
    }

    public function testConfiguration(): void
    {
        self::assertSame(DocumentContentTypeChecker::DEFAULT_CONTENT_TYPES, $this->processConfiguration([])['document_content_types']);
        self::assertSame(['image/png'], $this->processConfiguration(['document_content_types' => ['Image/PNG']])['document_content_types']);
    }

    public function testInvalidContentTypeIsRefusedInTheConfiguration(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration(['document_content_types' => ['text/plain; charset=utf-8']]);
    }

    private function assertDownload(string $contentType, string $content): void
    {
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', $contentType);
        self::assertResponseHeaderSame('Content-Disposition', 'attachment');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertSame($content, $this->client->getResponse()->getContent());
    }

    /**
     * @param string[] $contentTypes
     */
    private function dispatchResponse(Response $response, array $contentTypes = DocumentContentTypeChecker::DEFAULT_CONTENT_TYPES): Response
    {
        $listener = new DocumentContentTypeListener(new DocumentContentTypeChecker($contentTypes), new RequestMatcher());
        $listener->onKernelResponse(new ResponseEvent(self::$kernel, new Request(), HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function processConfiguration(array $config): array
    {
        return new Processor()->processConfiguration(new Configuration(), [
            ['type' => 'in_memory', 'allowed_origins' => ['https://example.org'], ...$config],
        ]);
    }

    /**
     * @param array<string, string> $query
     */
    private function request(string $method, string $path, array $query, ?string $content = null, ?string $contentType = null): void
    {
        $server = ['HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3'];
        if (null !== $contentType) {
            $server['CONTENT_TYPE'] = $contentType;
        }

        $this->client->request($method, $path.'?'.http_build_query($query), [], [], $server, $content);
    }
}
