<?php

namespace App\Services;

use App\Models\Act;
use App\Models\ActMaterial;
use App\Models\Material;
use App\Models\Promotion;
use App\Models\User;

/**
 * Полевые действия с актом (утверждение бригадиром, правка состава,
 * подтверждение монтажником) — вынесены из ActController, чтобы веб и
 * мобильный API (App\Http\Controllers\Api\ActController) не расходились
 * в логике гейтов/истории. Авторизация (ActPolicy) остаётся на вызывающей
 * стороне — сюда попадают только уже проверенные действия.
 */
class ActService
{
    public function approve(Act $act, User $user): Act
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($act, $user) {
            // Отмена заявки могла снять акт с согласования после открытия карточки.
            $locked = Act::lockForUpdate()->findOrFail($act->id);
            \Illuminate\Support\Facades\Gate::forUser($user)->authorize('foremanReview', $locked);
            $locked->update([
                'status'              => 'approved',
                'foreman_reviewed_by' => $user->id,
                'foreman_reviewed_at' => now(),
            ]);
            $this->logHistory($locked, $user->id, 'approved');

            return $act->refresh();
        });
    }

    public function addMaterial(Act $act, User $user, int $materialId, float $quantity): ActMaterial
    {
        $material = Material::findOrFail($materialId);

        $actMaterial = $act->materials()->create([
            'material_id'   => $material->id,
            'material_name' => $material->name,
            'material_code' => $material->code,
            'material_unit' => $material->unit,
            'price_at_time' => $material->price,
            'quantity'      => $quantity,
            'created_by'    => $user->id,
        ]);

        $this->flagMaterialsChanged($act, $user->id);
        $this->flagMaterialsCorrected($act);
        $this->logHistory(
            $act, $user->id, 'material_added', null, null,
            "{$actMaterial->material_name} — {$actMaterial->quantity} {$actMaterial->material_unit}",
            $actMaterial->id
        );

        return $actMaterial;
    }

    public function updateMaterial(Act $act, ActMaterial $material, User $user, float $quantity): ActMaterial
    {
        $old = "{$material->material_name} — {$material->quantity} {$material->material_unit}";
        $material->update(['quantity' => $quantity]);
        $new = "{$material->material_name} — {$material->quantity} {$material->material_unit}";

        $this->flagMaterialsChanged($act, $user->id);
        $this->flagMaterialsCorrected($act);
        $this->logHistory($act, $user->id, 'material_changed', 'quantity', $old, $new, $material->id);

        return $material;
    }

    public function removeMaterial(Act $act, ActMaterial $material, User $user): void
    {
        $old = "{$material->material_name} — {$material->quantity} {$material->material_unit}";
        $material->delete();

        $this->flagMaterialsChanged($act, $user->id);
        $this->flagMaterialsCorrected($act);
        $this->logHistory($act, $user->id, 'material_removed', null, $old, null);
    }

    /**
     * Акция на уже созданном акте -- независимо от того, каким type он был
     * создан. Если акция назначается, акт становится type=regular заодно
     * (модель Act::booted() и так требует type=regular при promotion_id !=
     * null -- ремонтный акт по определению бесплатный, акция там
     * противоречива, см. память project-acts-feature). Обратный переход
     * (снятие акции) type не трогает -- если акт уже "обычный", это его
     * состояние, снятие акции само по себе не делает его снова ремонтным.
     * Право (совпадает ли type заявки/ConnectionRequest с allows_promotion)
     * проверяется в контроллере до вызова -- сюда попадают только уже
     * провалидированные действия, как и у остальных методов сервиса.
     */
    public function updatePromotion(Act $act, User $user, ?int $promotionId): Act
    {
        $old = $act->promotion_name ?? 'нет акции';

        if ($promotionId === null) {
            $act->promotion_id    = null;
            $act->promotion_name  = null;
            $act->promotion_price = null;
        } else {
            $promotion = Promotion::findOrFail($promotionId);
            $act->type             = 'regular';
            $act->promotion_id     = $promotion->id;
            $act->promotion_name   = $promotion->name;
            $act->promotion_price  = $promotion->price;
        }
        $act->save();

        $new = $act->promotion_name ?? 'нет акции';

        $this->flagMaterialsChanged($act, $user->id);
        $this->flagMaterialsCorrected($act);
        $this->logHistory($act, $user->id, 'promotion_changed', 'promotion', $old, $new);

        return $act;
    }

    /**
     * Ручная отметка "бесплатно для абонента" — независима от акций
     * (Promotion рассчитана на фиксированную цену по каталогу, здесь же
     * просто обнуляется К ОПЛАТЕ целиком, например когда переделка по вине
     * компании/гарантийный случай). Авторизация отдельная от editMaterials
     * (см. ActPolicy::editFree) — шире бригадира/admin, но без операторов ТП
     * и рядовых монтажников (решение владельца бизнеса, 2026-12-09).
     */
    public function setFreeForSubscriber(Act $act, User $user, bool $free): Act
    {
        $old = $act->free_for_subscriber ? 'да' : 'нет';

        $act->free_for_subscriber    = $free;
        $act->free_for_subscriber_by = $free ? $user->id : null;
        $act->free_for_subscriber_at = $free ? now() : null;
        $act->save();

        $this->flagMaterialsChanged($act, $user->id);
        $this->flagMaterialsCorrected($act);
        $this->logHistory($act, $user->id, 'free_for_subscriber_changed', 'free_for_subscriber', $old, $free ? 'да' : 'нет');

        return $act;
    }

    public function acknowledge(Act $act, User $user): Act
    {
        $act->history()->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
        $act->update(['materials_changed_at' => null]);
        $this->logHistory($act, $user->id, 'acknowledged');

        return $act;
    }

    /** Флаг "монтажнику есть что подтвердить" — не поднимаем, если бригадир правит акт, который сам же создал. */
    private function flagMaterialsChanged(Act $act, int $editorId): void
    {
        if ($act->created_by !== $editorId) {
            $act->materials_changed_at = now();
            $act->save();
        }
    }

    /**
     * Постоянная, НЕ снимаемая пометка "акт правили уже после утверждения
     * бригадиром" (2026-08-04) — в отличие от materials_changed_at (гасится
     * через acknowledge(), это просто уведомление монтажнику), эта
     * проставляется один раз и остаётся навсегда как факт истории акта.
     * Пока акт ещё в pending_foreman — это обычная, ожидаемая правка перед
     * утверждением, не "исправление задним числом", поэтому не отмечаем.
     */
    private function flagMaterialsCorrected(Act $act): void
    {
        if ($act->status !== 'pending_foreman' && $act->materials_corrected_at === null) {
            $act->materials_corrected_at = now();
            $act->save();
        }
    }

    private function logHistory(
        Act $act, int $userId, string $action,
        ?string $field = null, ?string $old = null, ?string $new = null,
        ?int $relatedMaterialId = null
    ): void {
        $act->history()->create([
            'user_id'             => $userId,
            'action'              => $action,
            'field'               => $field,
            'old_value'           => $old,
            'new_value'           => $new,
            'related_material_id' => $relatedMaterialId,
        ]);
    }
}
