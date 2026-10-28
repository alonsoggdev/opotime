<?php

use App\Controllers\Api\TopicController;
use App\Models\UserTopicModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;

/**
 * @internal
 */
final class TopicBatchStoreTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private function storeBatch(array $topics): \CodeIgniter\HTTP\ResponseInterface
    {
        $request = Services::incomingrequest(null, false);
        $request->setBody(json_encode(['topics' => $topics]));
        $request->setHeader('Content-Type', 'application/json');
        $request->user = ['id' => $this->createUser()];

        $controller = new TopicController();
        $controller->initController($request, Services::response(null, false), Services::logger());

        return $controller->store();
    }

    private function createUser(): int
    {
        $this->db->table('users')->insert([
            'email'      => 'test@example.com',
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    public function testBatchWithLongTitleIsStoredTruncated(): void
    {
        $long = str_repeat('Régimen jurídico de las Administraciones Públicas. ', 10);

        $response = $this->storeBatch([
            ['title' => 'Tema corto', 'topic_number' => 1],
            ['title' => $long, 'topic_number' => 2],
        ]);

        $this->assertSame(201, $response->getStatusCode());

        $topics = $this->db->table('topics')->orderBy('topic_number')->get()->getResultArray();
        $this->assertCount(2, $topics);
        $this->assertLessThanOrEqual(255, mb_strlen($topics[1]['title']));
        $this->assertSame(trim($long), $topics[1]['description']);
    }

    public function testBatchWithInvalidNumbersFallsBack(): void
    {
        $response = $this->storeBatch([
            ['title' => 'Tema cero', 'topic_number' => 0],
            ['title' => 'Tema enorme', 'topic_number' => 999999],
        ]);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(2, (new UserTopicModel())->countAllResults());
    }
}
