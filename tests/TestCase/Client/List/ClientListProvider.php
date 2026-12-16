<?php

namespace App\Test\TestCase\Client\List;

use App\Module\User\Enum\UserRole;

class ClientListProvider
{
    /**
     * Returns every filter combination.
     * Fixtures are defined once in the test class; only filter params, expected IDs, and user role vary per case.
     * Expected client IDs express *what the response should contain*.
     *
     * @return array GET params with valid filter values
     */
    public static function clientListFilterCases(): array
    {
        $newcomerAttributes = ['id' => 42, 'user_role_id' => UserRole::NEWCOMER];

        // The IDs of the entries can be found in the Test class usersToInsert() and clientsToInsert()
        // There are 3 "custom" filters unassigned, assigned_to_me, deleted
        return [
            // * Filter "user"
            'unassigned' => [
                'filterQueryParamsArr' => ['user' => ''],
                'expectedClientIds' => [1, 2],
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            'assigned to user' => [
                'filterQueryParamsArr' => ['user' => 42],
                'expectedClientIds' => [3, 4],
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            'unassigned and assigned to me' => [
                'filterQueryParamsArr' => ['user' => ['', 1]],
                'expectedClientIds' => [1, 2, 10, 12],
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Filter "deleted-assigned-user"
            'deleted assigned user' => [
                'filterQueryParamsArr' => ['deleted-assigned-user' => 1],
                'expectedClientIds' => [13], // Only client linked to the soft-deleted user 44
                'authenticatedUserAttributes' => ['id' => 42, 'user_role_id' => UserRole::MANAGING_ADVISOR],
            ],
            // * Filter "deleted"
            'deleted' => [
                'filterQueryParamsArr' => ['deleted' => 1],
                'expectedClientIds' => [5, 7, 11], // Managing advisor needed for the deleted filter
                'authenticatedUserAttributes' => ['id' => 42, 'user_role_id' => UserRole::MANAGING_ADVISOR],
            ],
            // * Filter "status"
            'status' => [
                'filterQueryParamsArr' => ['status' => 68],
                'expectedClientIds' => [4, 10], // Non-deleted clients with status 68
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Search filter "name" (single word)
            'name' => [
                'filterQueryParamsArr' => ['name' => 'th'],
                'expectedClientIds' => [2, 3, 4, 8, 9, 10, 12], // Non-deleted clients whose full name contains "th"
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Search filter "name firstname lastname" (two words — each matched against first/last name)
            'name with space' => [
                'filterQueryParamsArr' => ['name' => 'i w'],
                'expectedClientIds' => [3, 8, 12], // Third Williams, Eighth Wilson, Twelfth Ivanov
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Filter combination "status" + "name"
            'status and name' => [
                'filterQueryParamsArr' => ['status' => [68, 69], 'name' => 'enth'],
                'expectedClientIds' => [10], // Tenth Evans: status 68, non-deleted, name contains "enth"
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Filter combination "user" + "status"
            'user and status' => [
                'filterQueryParamsArr' => ['status' => [68, 69], 'user' => [1, 42]],
                'expectedClientIds' => [4, 10, 12],
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            // * Filter combination "status" + "user" + "deleted" — role check
            'newcomer deleted' => [ // Newcomer may not filter deleted clients → empty result
                'filterQueryParamsArr' => ['status' => [68], 'user' => [42, 43], 'deleted' => 1],
                'expectedClientIds' => [],
                'authenticatedUserAttributes' => $newcomerAttributes,
            ],
            'status user deleted filter' => [ // Same params as above but as managing advisor
                'filterQueryParamsArr' => ['status' => [68], 'user' => [42, 43], 'deleted' => 1],
                'expectedClientIds' => [7, 11],
                'authenticatedUserAttributes' => ['id' => 42, 'user_role_id' => UserRole::MANAGING_ADVISOR],
            ],
        ];
    }

    /**
     * Returns invalid filters.
     *
     * @return array
     */
    public static function clientListInvalidFilterCases(): array
    {
        return [
            // Invalid "user" filter
            [
                'filterQueryParamsArr' => ['user' => 'invalid_value'],
                // Provide letters instead of empty string, numeric or array
                'expectedBody' => [
                    'status' => 'error',
                    'message' => 'Invalid filter format "user".',
                ],
            ],
            [
                'filterQueryParamsArr' => ['status' => 'invalid_value'],
                // Provide letters instead of empty string, numeric or array
                'expectedBody' => [
                    'status' => 'error',
                    'message' => 'Invalid filter format "status".',
                ],
            ],
        ];
    }
}
