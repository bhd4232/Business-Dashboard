<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;

class CompanyContext
{
    protected ?Company $company = null;

    protected bool $allCompanies = false;

    protected bool $noCompanyAccess = false;

    public function set(?Company $company): self
    {
        $this->company = $company;
        $this->allCompanies = false;
        $this->noCompanyAccess = false;

        return $this;
    }

    public function all(): self
    {
        $this->company = null;
        $this->allCompanies = true;
        $this->noCompanyAccess = false;

        return $this;
    }

    public function none(): self
    {
        $this->company = null;
        $this->allCompanies = false;
        $this->noCompanyAccess = true;

        return $this;
    }

    public function clear(): self
    {
        $this->company = null;
        $this->allCompanies = false;
        $this->noCompanyAccess = false;

        return $this;
    }

    /** @return array{0: ?Company, 1: bool, 2: bool} the context as it is now, to hand back to restore() */
    public function snapshot(): array
    {
        return [$this->company, $this->allCompanies, $this->noCompanyAccess];
    }

    /** @param  array{0: ?Company, 1: bool, 2: bool}  $snapshot */
    public function restore(array $snapshot): self
    {
        [$this->company, $this->allCompanies, $this->noCompanyAccess] = $snapshot;

        return $this;
    }

    /**
     * Runs $callback with $company open, then puts the context back exactly as
     * it was (a company, all, none or cleared).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function within(Company $company, callable $callback): mixed
    {
        [$before, $all, $none] = [$this->company, $this->allCompanies, $this->noCompanyAccess];

        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->company = $before;
            $this->allCompanies = $all;
            $this->noCompanyAccess = $none;
        }
    }

    /**
     * Runs the callback inside the company that owns the record, when nothing
     * has chosen a company yet (a webhook, a queued job, a command). If a
     * company, "all companies" or "no access" is already set, that choice stands.
     * Model hooks use this so their follow-up queries do not depend on who
     * happened to save the record (audit SEC-18).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAsCompanyOf(Model $record, callable $callback): mixed
    {
        if ($this->hasCompany() || $this->allCompanies || $this->noCompanyAccess || blank($record->getAttribute('company_id'))) {
            return $callback();
        }

        $company = Company::query()->find($record->getAttribute('company_id'));

        return $company ? $this->within($company, $callback) : $callback();
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->getKey();
    }

    public function hasCompany(): bool
    {
        return $this->company !== null;
    }

    public function isAllCompanies(): bool
    {
        return $this->allCompanies;
    }

    public function deniesCompanyAccess(): bool
    {
        return $this->noCompanyAccess;
    }
}
