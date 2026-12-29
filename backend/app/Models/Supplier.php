<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Class Supplier
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $contact_person
 * @property string|null $npwp
 * @property string|null $bank_name
 * @property string|null $bank_account_number
 * @property string|null $bank_account_name
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Supplier extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'code',
        'name',
        'phone',
        'email',
        'address',
        'contact_person',
        'npwp',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'notes',
        'is_active',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Resolve the Supplier record owned by an authenticated SUPPLIER user account,
     * supporting exact email match, seeded demo alias (supplier@alpharo.co.id -> SUP00001),
     * and exact company name match on formatted account display names.
     */
    public static function resolveForUser(?User $user): ?self
    {
        if (! $user || strtoupper((string) $user->role) !== 'SUPPLIER') {
            return null;
        }

        if (! empty($user->supplier_id)) {
            return static::query()->find((int) $user->supplier_id);
        }

        $email = strtolower(trim((string) $user->email));
        if ($email !== '') {
            $emailMatches = static::query()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get();
            if ($emailMatches->count() === 1) {
                return $emailMatches->first();
            }
            if ($emailMatches->count() > 1) {
                return null;
            }

            if ($email === 'supplier@alpharo.co.id') {
                $demoSupplier = static::query()
                    ->where('code', 'SUP00001')
                    ->orWhereRaw('LOWER(name) = ?', ['pt synnex metrodata indonesia'])
                    ->first();
                if ($demoSupplier) {
                    return $demoSupplier;
                }
            }
        }

        return null;
    }

    public function ownsPurchase(PurchaseTransaction $purchase): bool
    {
        return $purchase->supplier_id
            ? (int) $purchase->supplier_id === (int) $this->id
            : strcasecmp($this->name, (string) $purchase->default_supplier) === 0;
    }
}
