<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Auth\PermissionManager;
use App\Models\DocumentModel;
use App\Models\SharedLinkModel;
use PHPUnit\Framework\TestCase;

final class SharedLinkTest extends TestCase
{
    private SharedLinkModel $linkModel;
    private DocumentModel $docModel;
    private int $docId = 0;
    /** @var list<int> */
    private array $createdLinkIds = [];

    protected function setUp(): void
    {
        $this->linkModel = new SharedLinkModel();
        $this->docModel = new DocumentModel();

        // Cria documento temporário para o teste
        $this->docId = (int) $this->docModel->create(
            'Doc Teste SharedLink',
            'Conteúdo compartilhado',
            null,
            1
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->createdLinkIds as $id) {
            $this->linkModel->deleteLink($id);
        }

        if ($this->docId > 0) {
            $this->docModel->delete($this->docId);
        }
    }

    public function testPermissionsForDocsShare(): void
    {
        // Admin e Editor possuem docs.share; Visualizador e Aprovador não
        $this->assertTrue(PermissionManager::can('Admin', 'docs.share'));
        $this->assertTrue(PermissionManager::can('Editor', 'docs.share'));
        $this->assertFalse(PermissionManager::can('Visualizador', 'docs.share'));
        $this->assertFalse(PermissionManager::can('Aprovador', 'docs.share'));
    }

    public function testCreateLinkWithoutPassword(): void
    {
        $link = $this->linkModel->createLink($this->docId, 1, null, null);
        $this->assertNotEmpty($link);
        $this->assertNotEmpty($link['token']);
        $this->createdLinkIds[] = (int) $link['id'];

        $found = $this->linkModel->findByToken($link['token']);
        $this->assertNotNull($found);
        $this->assertSame($this->docId, (int) $found['document_id']);
        $this->assertEmpty($found['password_hash']);
    }

    public function testCreateLinkWithPasswordAndExpiration(): void
    {
        $link = $this->linkModel->createLink($this->docId, 1, 'Segredo123', '2030-12-31 23:59:59');
        $this->assertNotEmpty($link);
        $this->createdLinkIds[] = (int) $link['id'];

        $byDoc = $this->linkModel->getByDocument($this->docId);
        $this->assertNotEmpty($byDoc);

        // Verifica que o hash da senha não é exposto na listagem, mas has_password é verdadeiro
        $this->assertArrayNotHasKey('password_hash', $byDoc[0]);
        $this->assertEquals(1, $byDoc[0]['has_password']);
        $this->assertStringStartsWith('2030-12-31', (string) $byDoc[0]['expires_at']);
    }

    public function testIncrementViewsAndDelete(): void
    {
        $link = $this->linkModel->createLink($this->docId, 1, null, null);
        $linkId = (int) $link['id'];
        $this->createdLinkIds[] = $linkId;

        $this->linkModel->incrementViews($linkId);
        $updated = $this->linkModel->findById($linkId);
        $this->assertSame(1, (int) $updated['views_count']);

        $this->linkModel->deleteLink($linkId);
        $afterDelete = $this->linkModel->findById($linkId);
        $this->assertEmpty($afterDelete);
    }
}
