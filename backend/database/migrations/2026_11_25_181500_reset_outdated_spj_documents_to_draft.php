<?php

use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Services\SpjService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spj_documents') || ! Schema::hasTable('spj_projects')) {
            return;
        }

        $service = app(SpjService::class);
        $projects = SpjProject::query()->get()->keyBy('project_id');

        SpjDocument::query()
            ->where('status', 'FINAL')
            ->where('is_external', false)
            ->chunkById(100, function ($documents) use ($projects, $service): void {
                foreach ($documents as $doc) {
                    $project = $projects->get($doc->project_id);
                    if (! $project || ! $service->isCurrentGeneration($project, $doc)) {
                        $doc->update(['status' => 'DRAFT']);
                    }
                }
            });
    }

    public function down(): void
    {
        // Outdated generated documents remain regeneratable from source data.
    }
};
