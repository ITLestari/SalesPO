<?php

namespace App\Policies;

use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Otorisasi PO (anti-IDOR): sales hanya PO miliknya; MPC & admin seluruh PO.
 * PO hanya dapat diubah/dibatalkan/disetujui saat status A (Aktif).
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, PurchaseOrder $order): Response
    {
        return $user->canManageAllOrders() || $order->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        if ($user->canManageAllOrders() || $user->employee_id !== null) {
            return Response::allow();
        }

        return Response::deny('Akun Anda belum ditautkan ke data salesman ERP. Hubungi admin.');
    }

    public function update(User $user, PurchaseOrder $order): Response
    {
        if ($this->view($user, $order)->denied()) {
            return Response::denyAsNotFound();
        }

        return $order->isEditable()
            ? Response::allow()
            : Response::deny("PO berstatus {$order->status->label()} tidak dapat diubah.");
    }

    public function cancel(User $user, PurchaseOrder $order): Response
    {
        if ($this->view($user, $order)->denied()) {
            return Response::denyAsNotFound();
        }

        return $order->isEditable()
            ? Response::allow()
            : Response::deny("PO berstatus {$order->status->label()} tidak dapat dibatalkan.");
    }

    public function approve(User $user, PurchaseOrder $order): Response
    {
        if (! $user->hasRole(UserRole::Mpc, UserRole::Admin)) {
            return Response::deny('Hanya MPC yang dapat menyetujui PO.');
        }

        return $order->isEditable()
            ? Response::allow()
            : Response::deny("PO berstatus {$order->status->label()} tidak dapat disetujui.");
    }

    public function requeue(User $user, PurchaseOrder $order): bool
    {
        return $user->isAdmin()
            && $order->status === PurchaseOrderStatus::Posted
            && $order->erp_status === ErpSyncStatus::Rejected;
    }

    public function viewRecap(User $user): bool
    {
        return $user->canManageAllOrders();
    }
}
