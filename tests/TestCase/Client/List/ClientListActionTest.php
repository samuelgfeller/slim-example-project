<?php

namespace App\Test\TestCase\Client\List;

use App\Infrastructure\Database\Hydrator;
use App\Module\Client\List\Data\ClientListResultCollection;
use App\Module\User\Data\UserData;
use App\Module\User\Enum\UserRole;
use App\Module\User\FindAbbreviatedNameList\Service\UserNameAbbreviator;
use App\Test\Fixture\ClientFixture;
use App\Test\Fixture\ClientStatusFixture;
use App\Test\Fixture\UserFixture;
use App\Test\Trait\AppTestTrait;
use App\Test\Trait\AuthorizationTestTrait;
use Fig\Http\Message\StatusCodeInterface;
use Odan\Session\SessionInterface;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use TestTraits\Trait\DatabaseTestTrait;
use TestTraits\Trait\FixtureTestTrait;
use TestTraits\Trait\HttpJsonTestTrait;
use TestTraits\Trait\HttpTestTrait;
use TestTraits\Trait\RouteTestTrait;

/**
 * - client list page action
 *   - authorization
 *   - unauthenticated
 * - client list with filter json request
 * - client list with invalid filters.
 */
class ClientListActionTest extends TestCase
{
    use AppTestTrait;
    use HttpTestTrait;
    use HttpJsonTestTrait;
    use RouteTestTrait;
    use DatabaseTestTrait;
    use FixtureTestTrait;
    use AuthorizationTestTrait;

    /**
     * Normal page action while having an active session.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     *
     * @return void
     */
    public function testClientListPageActionAuthorization(): void
    {
        // Insert logged-in user with the lowest privilege
        $userRow = $this->insertFixture(
            UserFixture::class,
            $this->addUserRoleId(['user_role_id' => UserRole::NEWCOMER]),
        );
        // Insert another user and status to fully load the different filter chip options
        $this->insertFixture(UserFixture::class);
        $this->insertFixture(ClientStatusFixture::class);

        $request = $this->createRequest('GET', $this->urlFor('client-list-page'));
        // Simulate logged-in user by setting the user_id session variable
        $this->container->get(SessionInterface::class)->set('user_id', $userRow['id']);

        $response = $this->app->handle($request);
        // Assert 200 OK
        self::assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
    }

    /**
     * Test client list page load without active session.
     *
     * @return void
     */
    public function testClientListPageActionUnauthenticated(): void
    {
        // Request route to client read page while not being logged in
        $requestRoute = $this->urlFor('client-list-page');
        $request = $this->createRequest('GET', $requestRoute);
        $response = $this->app->handle($request);
        // Assert 302 Found redirect to log in url
        self::assertSame(StatusCodeInterface::STATUS_FOUND, $response->getStatusCode());

        // Build expected login url with redirect to initial request route as UserAuthenticationMiddleware.php does
        $expectedLoginUrl = $this->urlFor('login-page', [], ['redirect' => $requestRoute]);
        self::assertSame($expectedLoginUrl, $response->getHeaderLine('Location'));
    }

    /**
     * Test list of clients with different kinds of filters.
     * Fixtures (full dataset) are inserted once from static helpers; the provider only varies
     * filter params, the expected client IDs (= behavior), and the authenticated user role.
     *
     * @param array $filterQueryParamsArr
     * @param array $expectedClientIds IDs of the clients that should appear in the response
     * @param array $authenticatedUserAttributes
     *
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     *
     * @return void
     */
    #[DataProviderExternal(ClientListProvider::class, 'clientListFilterCases')]
    public function testClientListWithFilterAction(
        array $filterQueryParamsArr,
        array $expectedClientIds,
        array $authenticatedUserAttributes,
    ): void {
        $this->insertFixture(UserFixture::class, self::usersToInsert());
        $this->insertFixture(ClientStatusFixture::class, self::clientStatusesToInsert());
        // Insert authenticated user before clients so the FK constraint is satisfied
        $loggedInUserId = $this->insertFixture(
            UserFixture::class,
            $this->addUserRoleId($authenticatedUserAttributes),
        )['id'];
        $this->insertFixture(ClientFixture::class, self::clientsToInsert());

        $this->container->get(SessionInterface::class)->set('user_id', $loggedInUserId);

        $request = $this->createJsonRequest(
            'GET',
            $this->urlFor('client-list', [], $filterQueryParamsArr)
        );

        $response = $this->app->handle($request);

        // Assert: 200 OK
        self::assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());

        // Fetch expected client rows by explicit IDs — no SQL string from provider
        $clientRows = empty($expectedClientIds)
            ? []
            : $this->findTableRowsWhere('client', 'client.id IN (' . implode(', ', $expectedClientIds) . ')');

        // Create expected array based on fixture records
        $expected['clients'] = [];
        foreach ($clientRows as $clientRow) {
            // camelCase according to Google recommendation https://stackoverflow.com/a/19287394/9013718
            $expected['clients'][] = [
                'id' => $clientRow['id'],
                'firstName' => $clientRow['first_name'],
                'lastName' => $clientRow['last_name'],
                'birthdate' => $clientRow['birthdate'],
                'location' => $clientRow['location'],
                'phone' => $clientRow['phone'],
                'sex' => $clientRow['sex'],
                'vigilanceLevel' => $clientRow['vigilance_level'],
                'userId' => $clientRow['user_id'],
                'clientStatusId' => $clientRow['client_status_id'],
                'age' => (new \DateTime())->diff(new \DateTime($clientRow['birthdate']))->y,
                // Below not asserted as this test is about filtering not authorization
                // 'personalInfoPrivilege' => null
                // 'clientStatusPrivilege' => 'NONE'
                // 'assignedUserPrivilege' => 'NONE'
                // 'noteCreationPrivilege' => null
            ];
        }
        $clientStatuses = $this->findTableRowsWhere('client_status', 'deleted_at IS NULL');
        foreach ($clientStatuses as $clientStatus) {
            $expected['statuses'][$clientStatus['id']] = $clientStatus['name'];
        }
        $allUsers = $this->findTableRowsWhere('user', 'deleted_at IS NULL');
        // Username abbreviator returns users in array with as key the user id and name the abbreviated name
        $expected['users'] = $this->container->get(UserNameAbbreviator::class)->abbreviateUserNames(
            $this->container->get(Hydrator::class)->hydrate($allUsers, UserData::class)
        );
        $expected['sexes'] = (new ClientListResultCollection())->sexes;

        // Get response json data
        $responseJson = $this->getJsonData($response);
        // Remove keys from response json that are not in the clients expected array
        foreach ($responseJson['clients'] as $key => $clientFromResponse) {
            // Replace client from response array with the same values but removed keys that are not in the expected array
            $responseJson['clients'][$key] = array_intersect_key($clientFromResponse, $expected['clients'][0] ?? []);
        }
        // The client list query has no ORDER BY, so the row order is not guaranteed (differs between MySQL and MariaDB)
        $sortById = static fn (array $a, array $b): int => $a['id'] <=> $b['id'];
        usort($expected['clients'], $sortById);
        usort($responseJson['clients'], $sortById);
        self::assertSame($expected, $responseJson);
    }

    /**
     * Full client dataset used across all filter test cases.
     * All relevant clients are inserted at once so each filter test also verifies
     * that clients outside the filter are NOT returned.
     *
     * @return array
     */
    private static function clientsToInsert(): array
    {
        $deletedAt = (new \DateTime())->format('Y-m-d H:i:s');

        return [
            // Unassigned
            ['id' => 1, 'user_id' => null, 'first_name' => 'First', 'last_name' => 'Doe'],
            ['id' => 2, 'user_id' => null, 'first_name' => 'Second', 'last_name' => 'Smith'],
            // Assigned to authenticated user (id 42, inserted separately)
            ['id' => 3, 'user_id' => 42, 'first_name' => 'Third', 'last_name' => 'Williams'],
            ['id' => 4, 'user_id' => 42, 'client_status_id' => 68, 'first_name' => 'Fourth', 'last_name' => 'Jones'],
            // Deleted
            ['id' => 5, 'deleted_at' => $deletedAt, 'first_name' => 'Fifth', 'last_name' => 'Brown'],
            // Deleted, assigned to user 43, status 68
            ['id' => 7, 'deleted_at' => $deletedAt, 'user_id' => 43, 'client_status_id' => 68, 'first_name' => 'Seventh', 'last_name' => 'Davis'],
            // Assigned to another user
            ['id' => 8, 'user_id' => 43, 'first_name' => 'Eighth', 'last_name' => 'Wilson'],
            ['id' => 9, 'user_id' => 43, 'first_name' => 'Ninth', 'last_name' => 'Taylor'],
            // Status 68 / 69, assigned to default user (id 1)
            ['id' => 10, 'client_status_id' => 68, 'first_name' => 'Tenth', 'last_name' => 'Evans'],
            ['id' => 12, 'client_status_id' => 69, 'first_name' => 'Twelfth', 'last_name' => 'Ivanov'],
            // Deleted, status 68, assigned to authenticated user 42
            ['id' => 11, 'client_status_id' => 68, 'deleted_at' => $deletedAt, 'user_id' => 42, 'first_name' => 'Eleventh', 'last_name' => 'Moore'],
            // Assigned to a soft-deleted user
            ['id' => 13, 'user_id' => 44, 'first_name' => 'Assigned to deleted user'],
        ];
    }

    /**
     * Users required to satisfy all FK references in clientsToInsert().
     * User 42 (authenticated) is inserted separately by the test method.
     *
     * @return array
     */
    private static function usersToInsert(): array
    {
        $deletedAt = (new \DateTime())->format('Y-m-d H:i:s');

        return [
            ['id' => 1],  // fixture default user_id for clients that don't override it
            ['id' => 43],
            ['id' => 44, 'deleted_at' => $deletedAt],
        ];
    }

    /**
     * Client statuses required to satisfy all FK references in clientsToInsert().
     *
     * @return array
     */
    private static function clientStatusesToInsert(): array
    {
        return [
            ['id' => 1],   // fixture default client_status_id
            ['id' => 68],
            ['id' => 69],
        ];
    }

    /**
     * Request list of clients but with invalid filter.
     *
     * @param array $filterQueryParamsArr Filter as GET paramets
     * @param array $expectedBody Expected response body
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     *
     * @return void
     */
    #[DataProviderExternal(ClientListProvider::class, 'clientListInvalidFilterCases')]
    public function testClientListActionInvalidFilters(array $filterQueryParamsArr, array $expectedBody): void
    {
        $loggedInUserId = $this->insertFixture(UserFixture::class)['id'];
        $this->container->get(SessionInterface::class)->set('user_id', $loggedInUserId);

        $request = $this->createJsonRequest(
            'GET',
            $this->urlFor('client-list', [], $filterQueryParamsArr)
        );

        $response = $this->app->handle($request);

        self::assertSame(StatusCodeInterface::STATUS_UNPROCESSABLE_ENTITY, $response->getStatusCode());

        $this->assertJsonData($expectedBody, $response);
    }

    public function testSaveFilterChipsClientList(): void
    {
        $loggedInUserId = $this->insertFixture(UserFixture::class)['id'];
        // Insert client assigned to authenticated user
        $clientRow = $this->insertFixture(ClientFixture::class, ['user_id' => $loggedInUserId]);

        $this->container->get(SessionInterface::class)->set('user_id', $loggedInUserId);

        $filterQueryParamsArr = [
            'user' => (string)$loggedInUserId,
            'filterIds[]' => 'assigned_to_me',
            'saveFilter' => '1',
        ];

        $request = $this->createJsonRequest(
            'GET',
            $this->urlFor('client-list', [], $filterQueryParamsArr)
        );

        $response = $this->app->handle($request);

        self::assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());

        // Check if the client was returned with the client id (the entire client list response data is already tested)
        $this->assertPartialJsonData(
            [0 => ['id' => $clientRow['id']]],
            $this->getJsonData($response)['clients']
        );

        // Check if the filter was saved in the database
        $filterSettingRow = $this->findTableRowsWhere(
            'user_filter_setting',
            "user_id = $loggedInUserId"
        )[0];
        self::assertEquals(
            ['user_id' => $loggedInUserId, 'filter_id' => 'assigned_to_me', 'module' => 'client-list'],
            $filterSettingRow
        );
    }
}
