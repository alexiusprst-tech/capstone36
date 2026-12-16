<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JiraService
{
    protected ?string $host;

    protected ?string $email;

    protected ?string $token;

    protected ?string $projectKey;

    public function __construct()
    {
        $this->host = rtrim((string) config('services.jira.host', ''), '/');
        $this->email = config('services.jira.email');
        $this->token = config('services.jira.token');
        $this->projectKey = config('services.jira.project_key');
    }

    /**
     * Test connection to Jira REST API using authenticated user profile.
     */
    public function testConnection(): array
    {
        if (empty($this->host) || empty($this->email) || empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Konfigurasi JIRA_HOST, JIRA_USER_EMAIL, atau JIRA_API_TOKEN belum lengkap.',
            ];
        }

        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                ])
                ->timeout(10)
                ->get("{$this->host}/rest/api/3/myself");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'user' => $response->json(),
                ];
            }

            return [
                'success' => false,
                'status' => $response->status(),
                'error' => $response->json() ?? $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('Jira testConnection exception: '.$e->getMessage());

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Create a new Issue in Jira.
     */
    public function createIssue(string $summary, string $description, string $issueType = 'Task'): array
    {
        if (empty($this->host) || empty($this->email) || empty($this->token) || empty($this->projectKey)) {
            Log::warning('JiraService: kredensial tidak lengkap.');

            return [
                'success' => false,
                'message' => 'Kredensial Jira belum lengkap.',
            ];
        }

        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/issue", [
                    'fields' => [
                        'project' => ['key' => $this->projectKey],
                        'summary' => $summary,
                        'issuetype' => ['name' => $issueType],
                        'description' => [
                            'type' => 'doc',
                            'version' => 1,
                            'content' => [
                                [
                                    'type' => 'paragraph',
                                    'content' => [
                                        [
                                            'type' => 'text',
                                            'text' => $description,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                Log::info('Jira Issue created successfully: '.$response->json('key'));

                return [
                    'success' => true,
                    'data' => $response->json(),
                ];
            }

            Log::error('Jira createIssue failed: '.$response->body());

            return [
                'success' => false,
                'status' => $response->status(),
                'error' => $response->json() ?? $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('Jira createIssue exception: '.$e->getMessage());

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get Issue details by key (e.g. CAPS-154).
     */
    public function getIssue(string $issueKey): array
    {
        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders(['Accept' => 'application/json'])
                ->get("{$this->host}/rest/api/3/issue/{$issueKey}");

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Inspect task details, its subtasks, acceptance criteria, and status.
     */
    public function inspectTask(string $issueKey): array
    {
        $res = $this->getIssue($issueKey);
        if (! $res['success']) {
            return $res;
        }

        $fields = $res['data']['fields'] ?? [];
        $subtasks = [];
        foreach ($fields['subtasks'] ?? [] as $st) {
            $statusName = $st['fields']['status']['name'] ?? '';
            $subtasks[] = [
                'key' => $st['key'],
                'summary' => $st['fields']['summary'] ?? '',
                'status' => $statusName,
                'done' => in_array(strtolower($statusName), ['done', 'selesai', 'closed', 'resolved']),
            ];
        }

        // Parse description if available
        $descriptionText = '';
        if (isset($fields['description']['content'])) {
            foreach ($fields['description']['content'] as $block) {
                if (isset($block['content'])) {
                    foreach ($block['content'] as $inline) {
                        $descriptionText .= ($inline['text'] ?? '').' ';
                    }
                }
                $descriptionText .= "\n";
            }
        }

        return [
            'success' => true,
            'key' => $res['data']['key'],
            'summary' => $fields['summary'] ?? '',
            'status' => $fields['status']['name'] ?? '',
            'issue_type' => $fields['issuetype']['name'] ?? '',
            'description' => trim($descriptionText),
            'subtasks' => $subtasks,
            'subtasks_count' => count($subtasks),
            'subtasks_done_count' => count(array_filter($subtasks, fn ($s) => $s['done'])),
        ];
    }

    /**
     * Get available workflow transitions for an Issue.
     */
    public function getTransitions(string $issueKey): array
    {
        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders(['Accept' => 'application/json'])
                ->get("{$this->host}/rest/api/3/issue/{$issueKey}/transitions");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'transitions' => $response->json('transitions') ?? [],
                ];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Change status of an issue (e.g. to "Done", "In Progress", "To Do").
     */
    public function changeStatus(string $issueKey, string $targetStatus = 'Done', ?string $comment = null): array
    {
        $transitionsRes = $this->getTransitions($issueKey);
        if (! $transitionsRes['success']) {
            return $transitionsRes;
        }

        $transitions = $transitionsRes['transitions'];
        $target = strtolower(trim($targetStatus));

        // Find matching transition by name or destination status name
        $matched = null;
        foreach ($transitions as $t) {
            $name = strtolower($t['name'] ?? '');
            $toName = strtolower($t['to']['name'] ?? '');
            if ($name === $target || $toName === $target) {
                $matched = $t;
                break;
            }
        }

        if (! $matched) {
            $available = array_map(fn ($t) => ($t['name'] ?? '').' (id: '.$t['id'].' -> '.($t['to']['name'] ?? '').')', $transitions);

            return [
                'success' => false,
                'message' => "Transisi status ke '{$targetStatus}' tidak ditemukan.",
                'available_transitions' => $available,
            ];
        }

        try {
            $payload = [
                'transition' => [
                    'id' => $matched['id'],
                ],
            ];

            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/issue/{$issueKey}/transitions", $payload);

            if ($response->successful() || $response->status() === 204) {
                if ($comment) {
                    $this->addComment($issueKey, $comment);
                }

                Log::info("Jira Issue {$issueKey} status changed to ".($matched['to']['name'] ?? $matched['name']));

                return [
                    'success' => true,
                    'new_status' => $matched['to']['name'] ?? $matched['name'],
                    'message' => "Status tiket {$issueKey} berhasil diubah menjadi '".($matched['to']['name'] ?? $matched['name'])."'",
                ];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json() ?? $response->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Add a comment to an existing Jira Issue.
     */
    public function addComment(string $issueKey, string $comment): array
    {
        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/issue/{$issueKey}/comment", [
                    'body' => [
                        'type' => 'doc',
                        'version' => 1,
                        'content' => [
                            [
                                'type' => 'paragraph',
                                'content' => [['type' => 'text', 'text' => $comment]],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Create a Subtask under a parent issue.
     */
    public function createSubtask(string $parentKey, string $summary, string $description = ''): array
    {
        try {
            $payload = [
                'fields' => [
                    'project' => ['key' => $this->projectKey],
                    'parent' => ['key' => $parentKey],
                    'summary' => $summary,
                    'issuetype' => ['name' => 'Subtask'],
                    'description' => [
                        'type' => 'doc',
                        'version' => 1,
                        'content' => [
                            [
                                'type' => 'paragraph',
                                'content' => [['type' => 'text', 'text' => $description ?: $summary]],
                            ],
                        ],
                    ],
                ],
            ];

            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/issue", $payload);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            // Fallback to 'Sub-task' if issue type name is hyphenated
            $payload['fields']['issuetype']['name'] = 'Sub-task';
            $responseFallback = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/issue", $payload);

            if ($responseFallback->successful()) {
                return ['success' => true, 'data' => $responseFallback->json()];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json() ?? $response->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Search issues using JQL (/rest/api/3/search/jql).
     */
    public function searchIssues(string $jql = 'project = CAPS ORDER BY created ASC', int $maxResults = 50): array
    {
        try {
            $response = Http::withBasicAuth($this->email, $this->token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->host}/rest/api/3/search/jql", [
                    'jql' => $jql,
                    'maxResults' => $maxResults,
                    'fields' => ['summary', 'status', 'issuetype', 'subtasks', 'description', 'parent', 'priority'],
                ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'total' => $response->json('total'),
                    'issues' => $response->json('issues') ?? [],
                ];
            }

            return ['success' => false, 'status' => $response->status(), 'error' => $response->json()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
