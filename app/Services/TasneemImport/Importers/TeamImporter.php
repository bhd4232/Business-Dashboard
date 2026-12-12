<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontTeamMember;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The management team the website kept in its code (`managementTeam`, lib/management.ts): name, role, short bio, photo
 * and the link to their profile page, in English and Bangla, in the website's order. A person already here with the
 * same name and role (Trash counts) is kept as they are.
 */
class TeamImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'team';
    }

    public function run(ImportContext $context): void
    {
        foreach ($this->export($context)->items('managementTeam') as $position => $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $role = trim((string) ($row['roleEn'] ?? ''));
            $name = $this->text($row['nameEn'] ?? null, 191);

            if ($id === '' || $role === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $present = StorefrontTeamMember::query()->withTrashed()
                ->where('role', Str::limit($role, 191, ''))
                ->where(fn ($query) => $name === null ? $query->whereNull('name') : $query->where('name', $name))
                ->first();

            if ($present !== null) {
                $context->remember($this->entity(), $id, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);
                $context->report->note($this->entity(), __('Team member ":name" already exists here (kept as it is).', ['name' => $name ?? $role]));

                continue;
            }

            $this->create($context, $id, fn (): StorefrontTeamMember => StorefrontTeamMember::query()->create([
                'name' => $name,
                'role' => Str::limit($role, 191, ''),
                'bio' => $this->text($row['bioEn'] ?? null),
                'photo' => $this->copy($context, $row['image'] ?? null, 'storefront/team'),
                'profile_url' => $this->text($row['profileHref'] ?? null, 500),
                'translations' => $this->translations($row, ['name' => 'nameBn', 'role' => 'roleBn', 'bio' => 'bioBn']),
                'sort_order' => $position,
                'is_active' => true,
            ]));
        }
    }
}
