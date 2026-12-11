<?php

namespace App\Policies;

use App\Models\ProductOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Otorisasi PO (anti-IDOR). Tanpa kolom status (ADR-0007):
 * - Sales hanya melihat PO untuk dirinya; PO milik orang lain → 404 (bukan 403).
 * - Sales boleh mengubah/menghapus PO miliknya pada hari yang sama dengan tanggal order.
 * - MPC & Admin melihat, mengubah, dan menghapus semua PO kapan saja.
 */
class ProductOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAccess();
    }

    public function view(User $user, ProductOrder $order): Response
    {
        return $user->canManageAllOrders() || $order->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        return $user->canManageAllOrders() || $user->isSales()
            ? Response::allow()
            : Response::deny('Akun Anda tidak memiliki akses untuk membuat PO.');
    }

    public function update(User $user, ProductOrder $order): Response
    {
        return $this->change($user, $order, 'diubah');
    }

    public function delete(User $user, ProductOrder $order): Response
    {
        return $this->change($user, $order, 'dihapus');
    }

    public function viewRecap(User $user): bool
    {
        return $user->canManageAllOrders();
    }

    private function change(User $user, ProductOrder $order, string $verb): Response
    {
        if ($this->view($user, $order)->denied()) {
            return Response::denyAsNotFound();
        }

        if ($user->canManageAllOrders() || $order->isCreatedToday()) {
            return Response::allow();
        }

        return Response::deny("PO hanya dapat {$verb} sales pada hari yang sama dengan tanggal order. Hubungi MPC untuk perubahan.");
    }
}
