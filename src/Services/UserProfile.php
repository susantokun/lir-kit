<?php

namespace Lir\Kit\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Support\AccountStatus;

/**
 * The fuller profile on the Pengguna screen: photo, birth date, gender, job title, biography, and the reason and end
 * of a suspension. Each field needs its column on the users table (see the lir-kit-profile publish tag). Config
 * 'lir-kit.profile.enabled' forces it on or off; left empty, it is on once the suspension columns are there.
 */
class UserProfile
{
    /** @var list<string> */
    public const GENDERS = ['male', 'female'];

    /** @var list<string>|null */
    private ?array $columns = null;

    public function __construct(private UserDirectory $users) {}

    public function enabled(): bool
    {
        $setting = config('lir-kit.profile.enabled');

        if ($setting !== null && $setting !== '') {
            return filter_var($setting, FILTER_VALIDATE_BOOL);
        }

        // Only the kit's own migration adds both: a lone `gender` or `avatar` of the application does not switch it on.
        return array_diff(['status_reason', 'suspended_until'], $this->columns()) === [];
    }

    public function has(string $column): bool
    {
        return $this->enabled() && in_array($column, $this->columns(), true);
    }

    /**
     * @return list<string>
     */
    private function columns(): array
    {
        return $this->columns ??= Schema::connection($this->users->query()->getModel()->getConnectionName())->getColumnListing($this->users->table());
    }

    public function avatarColumn(): ?string
    {
        foreach ([(string) config('lir-kit.profile.avatar_column', 'avatar'), 'avatar_path'] as $column) {
            if ($this->has($column)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @return array<string, bool>
     */
    public function supports(): array
    {
        return [
            'avatar' => $this->avatarColumn() !== null,
            'birthday' => $this->has('birthday'),
            'gender' => $this->has('gender'),
            'biodata' => $this->has('biodata'),
            'status_reason' => $this->has('status_reason'),
            'suspension' => $this->has('suspended_until'),
        ];
    }

    /**
     * @return list<string>
     */
    public function statuses(): array
    {
        return $this->enabled() ? AccountStatus::ALL : [AccountStatus::ACTIVE, AccountStatus::INACTIVE];
    }

    /**
     * Rules of the profile fields. A reason is asked when the status moves away from active.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, list<mixed>>
     */
    public function rules(array $input, ?Model $user = null): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $rules = [];
        $status = $input['status'] ?? null;

        if ($this->has('birthday')) {
            $rules['birthday'] = ['sometimes', 'nullable', 'date', 'before_or_equal:today'];
        }

        if ($this->has('gender')) {
            $rules['gender'] = ['sometimes', 'nullable', Rule::in(self::GENDERS)];
        }

        if ($this->has('biodata')) {
            $rules['biodata'] = ['sometimes', 'nullable', 'string', 'max:2000'];
        }

        if ($this->has('status_reason')) {
            $changed = $status !== null && $status !== ($user?->getAttribute('status') ?? AccountStatus::ACTIVE);
            $needed = $status !== null && $status !== AccountStatus::ACTIVE && ($changed || array_key_exists('status_reason', $input));

            $rules['status_reason'] = [$needed ? 'required' : 'nullable', 'string', 'max:255'];
        }

        if ($this->has('suspended_until')) {
            $rules['suspended_until'] = $status === AccountStatus::SUSPENDED ? ['required', 'date', 'after:now'] : ['sometimes', 'nullable', 'date'];
        }

        return $rules;
    }

    /**
     * The columns to write from validated input; only what was sent is touched.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function attributes(array $data): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $attributes = [];

        foreach (['birthday', 'gender', 'biodata'] as $column) {
            if (array_key_exists($column, $data) && $this->has($column)) {
                $attributes[$column] = $data[$column];
            }
        }

        // The reason and the end date belong to the status they came with.
        if (isset($data['status'])) {
            if ($this->has('status_reason')) {
                if ($data['status'] === AccountStatus::ACTIVE) {
                    $attributes['status_reason'] = null;
                } elseif (array_key_exists('status_reason', $data)) {
                    $attributes['status_reason'] = $data['status_reason'];
                }
            }

            if ($this->has('suspended_until')) {
                $attributes['suspended_until'] = $data['status'] === AccountStatus::SUSPENDED && filled($data['suspended_until'] ?? null)
                    ? Carbon::parse($data['suspended_until'])
                    : null;
            }
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Model $user): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $value = fn (string $column) => $this->has($column) ? $user->getAttribute($column) : null;
        $birthday = $value('birthday');
        $until = $value('suspended_until');

        return [
            'birthday' => $birthday === null ? null : Carbon::parse($birthday)->toDateString(),
            'gender' => $value('gender'),
            'biodata' => $value('biodata'),
            'status_reason' => $value('status_reason'),
            'suspended_until' => $until === null ? null : Carbon::parse($until)->format('Y-m-d\TH:i'),
        ];
    }

    public function storeAvatar(Model $user, UploadedFile $file): void
    {
        $column = $this->avatarColumn();
        $this->forgetAvatar($user);
        $user->forceFill([$column => $file->store('avatars', $this->disk())])->save();
    }

    public function removeAvatar(Model $user): void
    {
        $column = $this->avatarColumn();
        $this->forgetAvatar($user);
        $user->forceFill([$column => null])->save();
    }

    public function forgetAvatar(Model $user): void
    {
        $path = $this->avatarPath($user);

        if ($path !== null) {
            Storage::disk($this->disk())->delete($path);
        }
    }

    public function avatarPath(Model $user): ?string
    {
        $column = $this->avatarColumn();

        return $column === null ? null : ($user->getAttribute($column) ?: null);
    }

    public function disk(): string
    {
        return (string) config('lir-kit.profile.disk', 'local');
    }
}
