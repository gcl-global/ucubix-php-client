<?php

declare(strict_types=1);

namespace Ucubix\PhpClient\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Ucubix\PhpClient\Dto\Category;
use Ucubix\PhpClient\Dto\Developer;
use Ucubix\PhpClient\Dto\Franchise;
use Ucubix\PhpClient\Dto\LicenseKey;
use Ucubix\PhpClient\Dto\Order;
use Ucubix\PhpClient\Dto\OrderItem;
use Ucubix\PhpClient\Dto\Media;
use Ucubix\PhpClient\Dto\Organisation;
use Ucubix\PhpClient\Dto\Platform;
use Ucubix\PhpClient\Dto\Product;
use Ucubix\PhpClient\Dto\Publisher;
use Ucubix\PhpClient\Exceptions\ApiException;
use Ucubix\PhpClient\Exceptions\AuthenticationException;
use Ucubix\PhpClient\Exceptions\RateLimitException;
use Ucubix\PhpClient\Exceptions\ValidationException;

class ClientTest extends TestCase
{
    private function createClient(array $responses): TestableUcubixClient
    {
        $mock = new MockHandler($responses);
        $handler = HandlerStack::create($mock);
        $guzzle = new GuzzleClient(['handler' => $handler]);

        return new TestableUcubixClient($guzzle);
    }

    /**
     * @param array<int, array{request: \Psr\Http\Message\RequestInterface}> $history Filled with sent requests
     */
    private function createClientWithHistory(array $responses, array &$history): TestableUcubixClient
    {
        $handler = HandlerStack::create(new MockHandler($responses));
        $handler->push(Middleware::history($history));

        return new TestableUcubixClient(new GuzzleClient(['handler' => $handler]));
    }

    private function sentQuery(array $history): array
    {
        parse_str($history[0]['request']->getUri()->getQuery(), $query);

        return $query;
    }

    private function orderAttributes(string $code = 'ORD-001'): array
    {
        return [
            'code' => $code, 'external_reference' => null, 'external_reference_attempt' => null,
            'status' => 'pending', 'total_price' => 100.00, 'srp' => 100.00, 'estimated_cost' => 80.00,
            'items_count' => 1, 'currency_code' => 'USD', 'order_date' => '2026-04-06T12:00:00.000000Z',
            'approved_at' => null, 'rejected_at' => null, 'delivered_at' => null,
            'distribution_model' => 'sale', 'rejection_note' => null,
        ];
    }

    private function orderItemAttributes(): array
    {
        return [
            'price' => 100.00, 'country_code' => 'SG', 'license_key_uuid' => null, 'fulfilled_at' => null,
            'created_at' => '2026-04-07T10:00:00.000000Z', 'updated_at' => '2026-04-07T10:00:00.000000Z',
        ];
    }

    private function jsonResponse(array $body, int $status = 200, array $headers = []): Response
    {
        return new Response(
            $status,
            array_merge(['Content-Type' => 'application/vnd.api+json'], $headers),
            json_encode($body),
        );
    }

    private function paginatedMeta(int $currentPage = 1, int $perPage = 15, int $total = 1, int $lastPage = 1): array
    {
        return [
            'meta' => ['page' => compact('currentPage', 'perPage', 'total', 'lastPage')],
            'links' => [
                'first' => 'http://localhost/api/v1/test?page[number]=1',
                'last' => "http://localhost/api/v1/test?page[number]={$lastPage}",
                'next' => $currentPage < $lastPage ? 'http://localhost/api/v1/test?page[number]=' . ($currentPage + 1) : null,
                'prev' => $currentPage > 1 ? 'http://localhost/api/v1/test?page[number]=' . ($currentPage - 1) : null,
            ],
        ];
    }

    // =========================================================================
    // Organisation
    // =========================================================================

    public function test_get_organisation(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'organisation' => ['uuid' => 'org-uuid', 'name' => 'My Organisation'],
                    'summary' => ['currencies' => 2, 'total_usd_equivalent' => '1000.00'],
                    'credit_lines' => [['currency' => 'USD', 'balance' => '500.00']],
                ],

            ]),
        ]);

        $org = $client->getOrganisation();

        $this->assertInstanceOf(Organisation::class, $org);
        $this->assertEquals('org-uuid', $org->uuid);
        $this->assertEquals('My Organisation', $org->name);
        $this->assertEquals(2, $org->summary->currencies);
        $this->assertEquals('1000.00', $org->summary->total_usd_equivalent);
        $this->assertCount(1, $org->credit_lines);
    }

    // =========================================================================
    // Products
    // =========================================================================

    public function test_get_products(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'p1', 'type' => 'products', 'attributes' => ['name' => 'Game 1', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => '2024-01-01T00:00:00.000000Z', 'regional_pricing' => [], 'metadata' => null]],
                    ['id' => 'p2', 'type' => 'products', 'attributes' => ['name' => 'Game 2', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => '2024-01-01T00:00:00.000000Z', 'regional_pricing' => [], 'metadata' => null]],
                ],
            ], $this->paginatedMeta(total: 2))),
        ]);

        $result = $client->getProducts();

        $this->assertCount(2, $result->data);
        $this->assertInstanceOf(Product::class, $result->data[0]);
        $this->assertEquals('Game 1', $result->data[0]->name);
        $this->assertEquals(2, $result->total);
    }

    public function test_get_products_with_filters(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'p1', 'type' => 'products', 'attributes' => ['name' => 'Filtered Game', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => '2024-01-01T00:00:00.000000Z', 'regional_pricing' => [], 'metadata' => null]],
                ],
            ], $this->paginatedMeta(perPage: 10))),
        ]);

        $result = $client->getProducts(['search' => 'Game', 'category' => 'cat-uuid'], page: 1, perPage: 10, sort: 'name');

        $this->assertCount(1, $result->data);
    }

    public function test_get_products_invalid_filter(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid filter(s): foo');
        $client->getProducts(['foo' => 'bar']);
    }

    public function test_get_orders_invalid_filter(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid filter(s): status');
        $client->getOrders(['status' => 'new']);
    }

    public function test_get_product(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'id' => 'prod-uuid',
                    'type' => 'products',
                    'attributes' => [
                        'name' => 'Test Game',
                        'summary' => 'A short summary',
                        'description' => 'A great game',
                        'release_date' => '2024-03-15T00:00:00.000000Z',
                        'type' => 'Game',
                        'created_at' => '2024-01-01T00:00:00.000000Z',
                        'regional_pricing' => [
                            ['region_code' => 'NA', 'reseller_wsp' => 75, 'countries' => [
                                ['country_name' => 'US', 'country_code' => 'us', 'price' => 49.99, 'estimated_cost' => 37.49, 'currency_code' => 'USD', 'is_promotion' => false, 'original_price' => 49.99, 'promotion_name' => null, 'promotion_end_date' => null, 'can_be_ordered' => true, 'in_stock' => true],
                            ]],
                        ],
                        'metadata' => null,
                    ],
                ],
            ]),
        ]);

        $product = $client->getProduct('prod-uuid');

        $this->assertInstanceOf(Product::class, $product);
        $this->assertEquals('prod-uuid', $product->id);
        $this->assertCount(1, $product->regional_pricing);
    }

    public function test_get_product_photos(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'ph1', 'attributes' => ['name' => 'photo1.jpg', 'file_name' => 'photo1.jpg', 'collection_name' => 'photos', 'mime_type' => 'image/jpeg', 'disk' => 's3', 'size' => 204800, 'order_column' => 1, 'url' => 'https://img.com/1.jpg', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-01-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductPhotos('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Media::class, $result->data[0]);
    }

    public function test_get_product_screenshots(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'ss1', 'attributes' => ['name' => 'screenshot1.jpg', 'file_name' => 'screenshot1.jpg', 'collection_name' => 'screenshots', 'mime_type' => 'image/jpeg', 'disk' => 's3', 'size' => 512000, 'order_column' => 1, 'url' => 'https://img.com/ss1.jpg', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-01-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductScreenshots('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Media::class, $result->data[0]);
    }

    public function test_get_product_categories(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'cat1', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => []]]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductCategories('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Category::class, $result->data[0]);
    }

    public function test_get_product_publishers(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'pub1', 'attributes' => ['name' => 'Big Publisher', 'website' => 'https://bigpublisher.com', 'about' => 'A major publisher', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductPublishers('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Publisher::class, $result->data[0]);
    }

    public function test_get_product_platforms(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'plat1', 'attributes' => ['name' => 'Steam', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductPlatforms('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Platform::class, $result->data[0]);
    }

    public function test_get_product_franchises(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'f1', 'attributes' => ['name' => 'Test Franchise', 'created_at' => '2024-01-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductFranchises('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Franchise::class, $result->data[0]);
    }

    public function test_get_product_developers(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'd1', 'attributes' => ['name' => 'Dev Studio', 'website' => 'https://devstudio.com', 'about' => 'An indie studio', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getProductDevelopers('prod-uuid');
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Developer::class, $result->data[0]);
    }

    // =========================================================================
    // Orders
    // =========================================================================

    public function test_get_orders(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'o1', 'type' => 'orders', 'attributes' => [
                        'code' => 'ORD-001', 'external_reference' => null, 'external_reference_attempt' => null,
                        'status' => 'pending', 'total_price' => 100.00, 'srp' => 100.00, 'estimated_cost' => 80.00,
                        'items_count' => 1, 'currency_code' => 'USD', 'order_date' => '2026-04-06T12:00:00.000000Z',
                        'approved_at' => null, 'rejected_at' => null, 'delivered_at' => null,
                        'distribution_model' => 'sale', 'rejection_note' => null,
                    ]],
                ],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getOrders();
        $this->assertCount(1, $result->data);
        $this->assertInstanceOf(Order::class, $result->data[0]);
        $this->assertEquals('ORD-001', $result->data[0]->code);
    }

    public function test_get_order(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'id' => 'order-uuid',
                    'type' => 'orders',
                    'attributes' => [
                        'code' => 'ORD-002',
                        'external_reference' => null,
                        'external_reference_attempt' => null,
                        'status' => 'fulfilled',
                        'total_price' => 199.90,
                        'srp' => 199.90,
                        'estimated_cost' => 150.00,
                        'items_count' => 2,
                        'currency_code' => 'USD',
                        'order_date' => '2026-04-05T10:00:00.000000Z',
                        'approved_at' => '2026-04-05T14:00:00.000000Z',
                        'rejected_at' => null,
                        'delivered_at' => null,
                        'distribution_model' => 'sale',
                        'rejection_note' => null,
                    ],
                ],
            ]),
        ]);

        $order = $client->getOrder('order-uuid');
        $this->assertEquals('order-uuid', $order->id);
        $this->assertEquals('fulfilled', $order->status);
        $this->assertEquals(199.90, $order->srp);
    }

    public function test_get_order_items(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'oi1', 'attributes' => [
                        'price' => 100.00, 'country_code' => 'SG', 'license_key_uuid' => 'lk1', 'fulfilled_at' => '2026-04-07T12:00:00Z',
                        'created_at' => '2026-04-07T10:00:00.000000Z', 'updated_at' => '2026-04-07T12:00:00.000000Z',
                    ]],
                    ['id' => 'oi2', 'attributes' => [
                        'price' => 99.90, 'country_code' => 'SG', 'license_key_uuid' => null, 'fulfilled_at' => null,
                        'created_at' => '2026-04-07T10:00:00.000000Z', 'updated_at' => '2026-04-07T10:00:00.000000Z',
                    ]],
                ],
            ], $this->paginatedMeta(total: 2))),
        ]);

        $result = $client->getOrderItems('order-uuid');
        $this->assertCount(2, $result->data);
        $this->assertTrue($result->data[0]->hasLicenseKey());
        $this->assertFalse($result->data[1]->hasLicenseKey());
        $this->assertEquals('SG', $result->data[0]->country_code);
    }

    public function test_create_order(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'order' => [
                        'uuid' => 'new-order-uuid',
                        'quantity' => 3,
                        'total_price' => 59.97,
                        'currency_code' => 'USD',
                        'date' => '2026-04-08T10:00:00.000000Z',
                        'status' => 'new',
                        'external_reference' => null,
                        'srp' => 59.97,
                        'estimated_cost' => 45.00,
                    ],
                ],
                'message' => 'Order created successfully',
            ], 201),
        ]);

        $order = $client->createOrder('prod-uuid', 3, 'NA');
        $this->assertEquals('new-order-uuid', $order->id);
        $this->assertEquals('new', $order->status);
    }

    public function test_update_order(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'order' => [
                        'uuid' => 'order-uuid',
                        'quantity' => 100,
                        'total_price' => 500.00,
                        'currency_code' => 'USD',
                        'date' => '2026-04-07T10:00:00.000000Z',
                        'status' => 'new',
                        'external_reference' => null,
                        'srp' => 500.00,
                        'estimated_cost' => 400.00,
                    ],
                ],
            ]),
        ]);

        $order = $client->updateOrder('order-uuid', 100);
        $this->assertEquals('new', $order->status);
    }

    public function test_cancel_order(): void
    {
        $client = $this->createClient([
            new Response(200, [], ''),
        ]);

        $result = $client->cancelOrder('order-uuid');
        $this->assertTrue($result);
    }

    // =========================================================================
    // License Keys
    // =========================================================================

    public function test_get_license_key(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    'id' => 'lk-uuid',
                    'type' => 'license-keys',
                    'attributes' => [
                        'license_key' => 'ABCD-EFGH-IJKL-MNOP',
                        'created_at' => '2024-01-15T10:30:00.000000Z',
                        'updated_at' => '2024-01-15T10:30:00.000000Z',
                    ],
                ],
            ]),
        ]);

        $key = $client->getLicenseKey('lk-uuid');
        $this->assertInstanceOf(LicenseKey::class, $key);
        $this->assertEquals('ABCD-EFGH-IJKL-MNOP', $key->license_key);
    }

    public function test_get_bulk_license_keys(): void
    {
        $client = $this->createClient([
            $this->jsonResponse([
                'data' => [
                    ['id' => 'lk1', 'attributes' => ['license_key' => 'KEY-1', 'created_at' => '2024-01-15T10:30:00.000000Z', 'updated_at' => '2024-01-15T10:30:00.000000Z']],
                    ['id' => 'lk2', 'attributes' => ['license_key' => 'KEY-2', 'created_at' => '2024-01-15T10:30:00.000000Z', 'updated_at' => '2024-01-15T10:30:00.000000Z']],
                    ['id' => 'lk3', 'attributes' => ['license_key' => 'KEY-3', 'created_at' => '2024-01-15T10:30:00.000000Z', 'updated_at' => '2024-01-15T10:30:00.000000Z']],
                ],
            ]),
        ]);

        $keys = $client->getBulkLicenseKeys(['lk1', 'lk2', 'lk3']);
        $this->assertCount(3, $keys);
        $this->assertEquals('KEY-1', $keys[0]->license_key);
        $this->assertEquals('KEY-3', $keys[2]->license_key);
    }

    // =========================================================================
    // Catalog Dictionaries
    // =========================================================================

    public function test_get_categories(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'c1', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => []]],
                    ['id' => 'c2', 'attributes' => ['name' => 'RPG', 'parent_id' => null, 'child_ids' => []]],
                ],
            ], $this->paginatedMeta(total: 2))),
        ]);

        $result = $client->getCategories();
        $this->assertCount(2, $result->data);
        $this->assertInstanceOf(Category::class, $result->data[0]);
    }

    public function test_get_publishers(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'p1', 'attributes' => ['name' => 'Publisher 1', 'website' => null, 'about' => null, 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getPublishers();
        $this->assertInstanceOf(Publisher::class, $result->data[0]);
    }

    public function test_get_platforms(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'pl1', 'attributes' => ['name' => 'Steam', 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getPlatforms();
        $this->assertInstanceOf(Platform::class, $result->data[0]);
    }

    public function test_get_developers(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'd1', 'attributes' => ['name' => 'Dev Studio', 'website' => null, 'about' => null, 'created_at' => '2024-01-01T00:00:00.000000Z', 'updated_at' => '2024-06-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getDevelopers();
        $this->assertInstanceOf(Developer::class, $result->data[0]);
    }

    public function test_get_franchises(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(array_merge([
                'data' => [['id' => 'f1', 'attributes' => ['name' => 'Test Franchise', 'created_at' => '2024-01-01T00:00:00.000000Z']]],
            ], $this->paginatedMeta())),
        ]);

        $result = $client->getFranchises();
        $this->assertInstanceOf(Franchise::class, $result->data[0]);
    }

    // =========================================================================
    // Includes (compound documents)
    // =========================================================================

    public function test_get_product_with_includes(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse([
                'data' => [
                    'id' => 'prod-uuid',
                    'type' => 'products',
                    'attributes' => [
                        'name' => 'Test Game', 'summary' => null, 'description' => null, 'release_date' => null,
                        'type' => 'Game', 'created_at' => null, 'metadata' => null,
                    ],
                    'relationships' => [
                        'categories' => ['data' => [['type' => 'product-categories', 'id' => 'cat1']]],
                        'publishers' => ['data' => [['type' => 'publishers', 'id' => 'pub1']]],
                        'photos' => ['data' => [['type' => 'media', 'id' => 'ph1'], ['type' => 'media', 'id' => 'ph2']]],
                        'screenshots' => ['data' => []],
                    ],
                ],
                'included' => [
                    ['type' => 'product-categories', 'id' => 'cat1', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => []]],
                    ['type' => 'publishers', 'id' => 'pub1', 'attributes' => ['name' => 'Pub', 'website' => null, 'about' => null, 'created_at' => null, 'updated_at' => null]],
                    ['type' => 'media', 'id' => 'ph1', 'attributes' => ['name' => 'a', 'file_name' => 'a.jpg', 'collection_name' => 'photos', 'mime_type' => 'image/jpeg', 'disk' => 's3', 'size' => 1, 'order_column' => 1, 'url' => 'https://img/a.jpg', 'created_at' => null, 'updated_at' => null]],
                    ['type' => 'media', 'id' => 'ph2', 'attributes' => ['name' => 'b', 'file_name' => 'b.jpg', 'collection_name' => 'photos', 'mime_type' => 'image/jpeg', 'disk' => 's3', 'size' => 1, 'order_column' => 2, 'url' => 'https://img/b.jpg', 'created_at' => null, 'updated_at' => null]],
                ],
            ]),
        ], $history);

        $product = $client->getProduct('prod-uuid', include: ['categories', 'publishers', 'photos', 'screenshots']);

        $this->assertSame('categories,publishers,photos,screenshots', $this->sentQuery($history)['include']);
        $this->assertCount(1, $product->categories);
        $this->assertInstanceOf(Category::class, $product->categories[0]);
        $this->assertEquals('Action', $product->categories[0]->name);
        $this->assertInstanceOf(Publisher::class, $product->publishers[0]);
        $this->assertCount(2, $product->photos);
        $this->assertEquals('ph2', $product->photos[1]->id);
        $this->assertSame([], $product->screenshots);
        // Not requested => not loaded
        $this->assertNull($product->developers);
        $this->assertNull($product->platforms);
        $this->assertNull($product->franchises);
    }

    public function test_get_product_without_includes_sends_no_include_param(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(['data' => [
                'id' => 'prod-uuid', 'type' => 'products',
                'attributes' => ['name' => 'Test Game', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => null],
            ]]),
        ], $history);

        $product = $client->getProduct('prod-uuid');

        $this->assertArrayNotHasKey('include', $this->sentQuery($history));
        $this->assertNull($product->categories);
    }

    public function test_get_products_with_includes(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'p1', 'type' => 'products', 'attributes' => ['name' => 'A', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => null],
                        'relationships' => ['platforms' => ['data' => [['type' => 'product-platforms', 'id' => 'pl1']]]]],
                    ['id' => 'p2', 'type' => 'products', 'attributes' => ['name' => 'B', 'summary' => null, 'description' => null, 'release_date' => null, 'type' => 'Game', 'created_at' => null],
                        'relationships' => ['platforms' => ['data' => [['type' => 'product-platforms', 'id' => 'pl1']]]]],
                ],
                'included' => [
                    ['type' => 'product-platforms', 'id' => 'pl1', 'attributes' => ['name' => 'Steam', 'created_at' => null, 'updated_at' => null]],
                ],
            ], $this->paginatedMeta(total: 2))),
        ], $history);

        $result = $client->getProducts(filters: ['search' => 'x'], include: ['platforms']);

        $query = $this->sentQuery($history);
        $this->assertSame('platforms', $query['include']);
        $this->assertSame('x', $query['filter']['search']);
        $this->assertInstanceOf(Platform::class, $result->data[0]->platforms[0]);
        $this->assertEquals('Steam', $result->data[1]->platforms[0]->name);
    }

    public function test_get_order_with_order_items_include(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse([
                'data' => [
                    'id' => 'order-uuid', 'type' => 'orders', 'attributes' => $this->orderAttributes(),
                    'relationships' => ['order-items' => ['data' => [['type' => 'order-items', 'id' => 'oi1'], ['type' => 'order-items', 'id' => 'oi2']]]],
                ],
                'included' => [
                    ['type' => 'order-items', 'id' => 'oi1', 'attributes' => $this->orderItemAttributes()],
                    ['type' => 'order-items', 'id' => 'oi2', 'attributes' => $this->orderItemAttributes()],
                ],
            ]),
        ], $history);

        $order = $client->getOrder('order-uuid', include: ['order-items']);

        $this->assertSame('order-items', $this->sentQuery($history)['include']);
        $this->assertCount(2, $order->order_items);
        $this->assertInstanceOf(OrderItem::class, $order->order_items[0]);
        $this->assertEquals('oi2', $order->order_items[1]->id);
        $this->assertNull($order->order_items[0]->order);
    }

    public function test_get_orders_with_order_items_include(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'o1', 'type' => 'orders', 'attributes' => $this->orderAttributes(),
                        'relationships' => ['order-items' => ['data' => [['type' => 'order-items', 'id' => 'oi1']]]]],
                ],
                'included' => [
                    ['type' => 'order-items', 'id' => 'oi1', 'attributes' => $this->orderItemAttributes()],
                ],
            ], $this->paginatedMeta())),
        ], $history);

        $result = $client->getOrders(include: ['order-items']);

        $this->assertSame('order-items', $this->sentQuery($history)['include']);
        $this->assertEquals('oi1', $result->data[0]->order_items[0]->id);
    }

    public function test_get_order_items_with_order_include(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'oi1', 'type' => 'order-items', 'attributes' => $this->orderItemAttributes(),
                        'relationships' => ['order' => ['data' => ['type' => 'orders', 'id' => 'order-uuid']]]],
                ],
                'included' => [
                    ['type' => 'orders', 'id' => 'order-uuid', 'attributes' => $this->orderAttributes('ORD-777')],
                ],
            ], $this->paginatedMeta())),
        ], $history);

        $result = $client->getOrderItems('order-uuid', include: ['order']);

        $this->assertSame('order', $this->sentQuery($history)['include']);
        $this->assertInstanceOf(Order::class, $result->data[0]->order);
        $this->assertEquals('ORD-777', $result->data[0]->order->code);
    }

    public function test_get_categories_with_includes_resolves_from_primary_data(): void
    {
        // Per JSON:API, a resource already in primary data is not repeated in `included`.
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'c1', 'type' => 'product-categories', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => ['c2', 'c3']],
                        'relationships' => [
                            'parent' => ['data' => null],
                            'children' => ['data' => [['type' => 'product-categories', 'id' => 'c2'], ['type' => 'product-categories', 'id' => 'c3']]],
                        ]],
                    ['id' => 'c2', 'type' => 'product-categories', 'attributes' => ['name' => 'Shooter', 'parent_id' => 'c1', 'child_ids' => []],
                        'relationships' => [
                            'parent' => ['data' => ['type' => 'product-categories', 'id' => 'c1']],
                            'children' => ['data' => []],
                        ]],
                ],
                'included' => [
                    ['type' => 'product-categories', 'id' => 'c3', 'attributes' => ['name' => 'Platformer', 'parent_id' => 'c1', 'child_ids' => []]],
                ],
            ], $this->paginatedMeta(total: 2))),
        ], $history);

        $result = $client->getCategories(include: ['parent', 'children']);

        $this->assertSame('parent,children', $this->sentQuery($history)['include']);
        [$action, $shooter] = $result->data;
        $this->assertNull($action->parent);
        $this->assertEquals(['Shooter', 'Platformer'], array_map(fn(Category $c) => $c->name, $action->children));
        $this->assertEquals('Action', $shooter->parent->name);
        $this->assertSame([], $shooter->children);
    }

    public function test_get_product_categories_with_include(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'c2', 'type' => 'product-categories', 'attributes' => ['name' => 'Shooter', 'parent_id' => 'c1', 'child_ids' => []],
                        'relationships' => ['parent' => ['data' => ['type' => 'product-categories', 'id' => 'c1']]]],
                ],
                'included' => [
                    ['type' => 'product-categories', 'id' => 'c1', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => ['c2']]],
                ],
            ], $this->paginatedMeta())),
        ], $history);

        $result = $client->getProductCategories('prod-uuid', include: ['parent']);

        $this->assertSame('parent', $this->sentQuery($history)['include']);
        $this->assertEquals('Action', $result->data[0]->parent->name);
        $this->assertNull($result->data[0]->children);
    }

    public function test_get_all_order_items(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(array_merge([
                'data' => [
                    ['id' => 'oi1', 'type' => 'order-items', 'attributes' => $this->orderItemAttributes(),
                        'relationships' => ['order' => ['data' => ['type' => 'orders', 'id' => 'o1']]]],
                    ['id' => 'oi2', 'type' => 'order-items', 'attributes' => $this->orderItemAttributes(),
                        'relationships' => ['order' => ['data' => ['type' => 'orders', 'id' => 'o2']]]],
                ],
                'included' => [
                    ['type' => 'orders', 'id' => 'o1', 'attributes' => $this->orderAttributes('ORD-1')],
                    ['type' => 'orders', 'id' => 'o2', 'attributes' => $this->orderAttributes('ORD-2')],
                ],
            ], $this->paginatedMeta(total: 2))),
        ], $history);

        $result = $client->getAllOrderItems(page: 2, perPage: 50, sort: '-created_at', include: ['order']);

        $query = $this->sentQuery($history);
        $this->assertSame('order-items', $history[0]['request']->getUri()->getPath());
        $this->assertSame(['number' => '2', 'size' => '50'], $query['page']);
        $this->assertSame('-created_at', $query['sort']);
        $this->assertSame('order', $query['include']);
        $this->assertCount(2, $result->data);
        $this->assertEquals('ORD-1', $result->data[0]->order->code);
        $this->assertEquals('ORD-2', $result->data[1]->order->code);
    }

    public function test_get_order_item(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse([
                'data' => ['id' => 'oi1', 'type' => 'order-items', 'attributes' => $this->orderItemAttributes(),
                    'relationships' => ['order' => ['data' => ['type' => 'orders', 'id' => 'o1']]]],
                'included' => [
                    ['type' => 'orders', 'id' => 'o1', 'attributes' => $this->orderAttributes('ORD-9')],
                ],
            ]),
        ], $history);

        $item = $client->getOrderItem('oi1', include: ['order']);

        $this->assertSame('order-items/oi1', $history[0]['request']->getUri()->getPath());
        $this->assertSame('order', $this->sentQuery($history)['include']);
        $this->assertInstanceOf(OrderItem::class, $item);
        $this->assertEquals('oi1', $item->id);
        $this->assertEquals('ORD-9', $item->order->code);
    }

    public function test_get_order_item_without_include(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse(['data' => ['id' => 'oi1', 'type' => 'order-items', 'attributes' => $this->orderItemAttributes()]]),
        ], $history);

        $item = $client->getOrderItem('oi1');

        $this->assertArrayNotHasKey('include', $this->sentQuery($history));
        $this->assertEquals(100.00, $item->price);
        $this->assertNull($item->order);
    }

    public function test_get_category(): void
    {
        $history = [];
        $client = $this->createClientWithHistory([
            $this->jsonResponse([
                'data' => ['id' => 'c2', 'type' => 'product-categories', 'attributes' => ['name' => 'Shooter', 'parent_id' => 'c1', 'child_ids' => ['c3']],
                    'relationships' => [
                        'parent' => ['data' => ['type' => 'product-categories', 'id' => 'c1']],
                        'children' => ['data' => [['type' => 'product-categories', 'id' => 'c3']]],
                    ]],
                'included' => [
                    ['type' => 'product-categories', 'id' => 'c1', 'attributes' => ['name' => 'Action', 'parent_id' => null, 'child_ids' => ['c2']]],
                    ['type' => 'product-categories', 'id' => 'c3', 'attributes' => ['name' => 'Tactical', 'parent_id' => 'c2', 'child_ids' => []]],
                ],
            ]),
        ], $history);

        $category = $client->getCategory('c2', include: ['parent', 'children']);

        $this->assertSame('product-categories/c2', $history[0]['request']->getUri()->getPath());
        $this->assertSame('parent,children', $this->sentQuery($history)['include']);
        $this->assertEquals('Shooter', $category->name);
        $this->assertEquals('Action', $category->parent->name);
        $this->assertEquals('Tactical', $category->children[0]->name);
    }

    public function test_invalid_include_throws(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid include(s): order');
        $client->getProduct('prod-uuid', include: ['categories', 'order']);
    }

    public function test_invalid_order_include_throws(): void
    {
        $client = $this->createClient([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid include(s): products');
        $client->getOrders(include: ['products']);
    }

    // =========================================================================
    // Rate Limiting & Error Handling
    // =========================================================================

    public function test_rate_limit_headers_extracted(): void
    {
        $client = $this->createClient([
            $this->jsonResponse(
                ['data' => ['organisation' => ['uuid' => 'x', 'name' => 'Test'], 'summary' => ['currencies' => 1, 'total_usd_equivalent' => '500.00'], 'credit_lines' => [['currency' => 'USD', 'balance' => '500.00']]]],
                200,
                ['X-RateLimit-Limit' => '100', 'X-RateLimit-Remaining' => '95'],
            ),
        ]);

        $client->getOrganisation();

        $this->assertEquals(100, $client->getRateLimitLimit());
        $this->assertEquals(95, $client->getRateLimitRemaining());
    }

    public function test_429_retry_then_success(): void
    {
        $client = $this->createClient([
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
            $this->jsonResponse(['data' => ['organisation' => ['uuid' => 'x', 'name' => 'Test'], 'summary' => ['currencies' => 1, 'total_usd_equivalent' => '500.00'], 'credit_lines' => [['currency' => 'USD', 'balance' => '500.00']]]]),
        ]);

        $org = $client->getOrganisation();
        $this->assertEquals('Test', $org->name);
    }

    public function test_429_retry_exhaustion(): void
    {
        $client = $this->createClient([
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
        ]);

        $this->expectException(RateLimitException::class);
        $client->getOrganisation();
    }

    public function test_custom_max_retry(): void
    {
        $client = $this->createClient([
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited'])),
        ]);

        $client->setMaxRetryOnRateLimit(1);
        $this->assertEquals(1, $client->getMaxRetryOnRateLimit());

        $this->expectException(RateLimitException::class);
        $client->getOrganisation();
    }

    public function test_429_retry_after_exceeds_max_wait_throws_without_sleeping(): void
    {
        $client = $this->createClient([
            new Response(429, ['Retry-After' => '30'], json_encode(['message' => 'Rate limited'])),
        ]);
        $client->setMaxRateLimitWait(5);

        $start = microtime(true);
        try {
            $client->getOrganisation();
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertEquals(30, $e->retryAfter);
        }
        $this->assertLessThan(1, microtime(true) - $start);
    }

    public function test_sliding_window_wait_exceeds_max_wait_throws_without_sleeping(): void
    {
        $org = ['data' => ['organisation' => ['uuid' => 'x', 'name' => 'Test'], 'summary' => ['currencies' => 1, 'total_usd_equivalent' => '500.00'], 'credit_lines' => [['currency' => 'USD', 'balance' => '500.00']]]];
        $client = $this->createClient([$this->jsonResponse($org), $this->jsonResponse($org)]);
        $client->setRequestsPerMinute(1)->setMaxRateLimitWait(5);

        $client->getOrganisation(); // fills the only slot

        $start = microtime(true);
        try {
            $client->getOrganisation(); // would need ~60s
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertGreaterThan(5, $e->retryAfter);
        }
        $this->assertLessThan(1, microtime(true) - $start);
    }

    public function test_401_throws_authentication_exception(): void
    {
        $client = $this->createClient([
            new Response(401, [], json_encode(['error' => ['message' => 'Unauthorized']])),
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionCode(401);
        $client->getOrganisation();
    }

    public function test_403_throws_authentication_exception(): void
    {
        $client = $this->createClient([
            new Response(403, [], json_encode(['message' => 'Forbidden'])),
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionCode(403);
        $client->getOrganisation();
    }

    public function test_422_throws_validation_exception(): void
    {
        $client = $this->createClient([
            new Response(422, [], json_encode([
                'message' => 'Order creation failed',
                'error' => 'Pricing information not found',
                'key' => 'region',
            ])),
        ]);

        $this->expectException(ValidationException::class);
        $client->createOrder('prod-uuid', 1, 'INVALID');
    }

    public function test_404_throws_api_exception(): void
    {
        $client = $this->createClient([
            new Response(404, [], json_encode(['message' => 'Not Found'])),
        ]);

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(404);
        $client->getOrder('non-existent-uuid');
    }

    public function test_500_throws_api_exception(): void
    {
        $client = $this->createClient([
            new Response(500, [], json_encode(['message' => 'Internal Server Error'])),
        ]);

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(500);
        $client->getOrganisation();
    }
}
