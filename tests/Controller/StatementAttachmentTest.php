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
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Xabbuh\XApi\Model\Attachment;
use Xabbuh\XApi\Model\Statement;
use XApi\LrsBundle\Tests\App\TestingKernel;

/**
 * Attachments sent with a form (alternate request syntax), and values of their headers.
 */
final class StatementAttachmentTest extends WebTestCase
{
    private const string CONTENT = "some text\nof a file";

    private const string STATEMENT = '39e24cc4-69af-4b01-a824-1fdc6ea8a3af';

    private KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return TestingKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testTheContentOfAFormFileIsKept(): void
    {
        $this->sendForm('PUT', self::statement(self::attachment()));
        self::assertSame(Response::HTTP_NO_CONTENT, $this->client->getResponse()->getStatusCode());

        $statement = $this->client->getRequest()->attributes->get('statement');
        self::assertInstanceOf(Statement::class, $statement);
        self::assertAttachment($statement);
    }

    public function testTheContentOfAFormFileIsKeptForABatch(): void
    {
        $this->sendForm('POST', sprintf('[%s]', self::statement(self::attachment())));
        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        self::assertAttachment($this->client->getRequest()->attributes->all()['statements'][0]);
    }

    /**
     * @param array<string, mixed> $attachment
     */
    #[DataProvider('provideAttachmentsWithControlCharacters')]
    public function testControlCharactersAreRefused(array $attachment): void
    {
        $statement = self::statement($attachment);

        foreach ([$statement, sprintf('[%s]', $statement)] as $content) {
            $this->client->request('POST', '/statements', server: [
                'CONTENT_TYPE'                  => 'application/json',
                'HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3',
            ], content: $content);

            self::assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideAttachmentsWithControlCharacters(): iterable
    {
        $attachment = [...self::attachment(), 'fileUrl' => 'https://example.org/file'];

        yield 'content type' => [[...$attachment, 'contentType' => "text/plain\r\nX-Other: 1"]];
        yield 'hash' => [[...$attachment, 'sha2' => "abc\nX-Other: 1"]];
    }

    private static function assertAttachment(Statement $statement): void
    {
        $attachment = $statement->getAttachments()[0] ?? null;

        self::assertInstanceOf(Attachment::class, $attachment);
        self::assertSame(self::CONTENT, $attachment->getContent());
        self::assertNull($attachment->getFileUrl());
    }

    /**
     * @return array<string, mixed>
     */
    private static function attachment(): array
    {
        return [
            'usageType'   => 'https://example.org/usage',
            'display'     => ['en' => 'File'],
            'contentType' => 'text/plain',
            'length'      => strlen(self::CONTENT),
            'sha2'        => hash('sha256', self::CONTENT),
        ];
    }

    private function sendForm(string $method, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xapi_');
        file_put_contents($path, self::CONTENT);

        try {
            $this->client->request('POST', '/statements?method='.$method, array_filter([
                'content'                  => $content,
                'Content-Type'             => 'application/json',
                'statementId'              => 'PUT' === $method ? self::STATEMENT : null,
                'X-Experience-API-Version' => '1.0.3',
            ]), ['file' => new UploadedFile($path, 'file.txt', 'text/plain', test: true)]);
        } finally {
            unlink($path);
        }
    }

    /**
     * @param array<string, mixed> $attachment
     */
    private static function statement(array $attachment): string
    {
        return json_encode([
            'id'          => self::STATEMENT,
            'actor'       => ['mbox' => 'mailto:agent@example.org'],
            'verb'        => ['id' => 'http://adlnet.gov/expapi/verbs/passed'],
            'object'      => ['id' => 'https://example.org/activity'],
            'attachments' => [$attachment],
        ], JSON_THROW_ON_ERROR);
    }
}
