<?php

namespace App\Models;

use App\Supports\CreditHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'category',
        'status',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function configs(): HasMany
    {
        return $this->hasMany(Config::class);
    }

    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    public function scopeSearch($query,$search){
        if($search){
            return $query->where('name','like','%'.$search.'%');
        }
    }
    
    public function scopeDate($query, $from, $to){
        if (strtotime($from)&&strtotime($to)) {
            return $query->whereBetween('created_at',[$from.' 00:00:00',$to.' 23:59:59']);
        }
        
    }

    public function scopeFullaccess($query){
        if(!auth()->user()->haveFullAccess())
            return $query->whereIn('id',auth()->user()->accounts->pluck('id'));
    }

    // Relaciones para sistema de créditos
    public function creditLimit(): HasOne
    {
        return $this->hasOne(AccountCreditLimit::class);
    }

    public function usageRecords(): HasMany
    {
        return $this->hasMany(UsageRecord::class);
    }

    // Métodos para gestión de créditos
    
    /**
     * Obtener uso mensual en USD
     */
    public function getMonthlyUsageInUsd(int $year = null, int $month = null): float
    {
        $year = $year ?? now()->year;
        $month = $month ?? now()->month;
        
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth();
        
        return (float) $this->usageRecords()
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('cost_final_user_usd');
    }

    /**
     * Obtener límite efectivo en créditos (solo límite base)
     * 
     * Lógica:
     * - Sin límite base = ilimitado (null)
     * - Con límite base = límite configurado
     */
    public function getEffectiveCreditLimit(int $year = null, int $month = null): ?int
    {
        // Obtener límite base (null si no existe)
        $baseLimit = $this->creditLimit ? $this->creditLimit->monthly_base_limit : null;
        
        return $baseLimit;
    }

    /**
     * Verificar si excedió el límite
     */
    public function hasExceededLimit(): bool
    {
        $effectiveLimit = $this->getEffectiveCreditLimit();
        if ($effectiveLimit === null) {
            return false; // Sin límite
        }
        
        $usageUsd = $this->getMonthlyUsageInUsd();
        $usageCredits = CreditHelper::usdToCredits($usageUsd);
        
        return $usageCredits >= $effectiveLimit;
    }

    /**
     * Obtener créditos restantes
     */
    public function getRemainingCredits(): ?int
    {
        $effectiveLimit = $this->getEffectiveCreditLimit();
        if ($effectiveLimit === null) {
            return null; // Ilimitado
        }
        
        $usageUsd = $this->getMonthlyUsageInUsd();
        $usageCredits = CreditHelper::usdToCredits($usageUsd);
        
        $remaining = $effectiveLimit - $usageCredits;
        return max(0, $remaining);
    }
}
