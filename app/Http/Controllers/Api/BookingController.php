<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    /**
     * Menerima data booking dari aplikasi eksternal.
     */
    public function store(Request $request)
    {
        $actor = $request->user();
        if (!$actor || (
            !$actor->isSuperAdmin()
            && !$actor->hasAnyRole(['admin', 'super admin', 'superadmin', 'sales', 'affiliate'])
            && !in_array(strtolower((string) $actor->role), ['admin', 'super admin', 'superadmin', 'sales', 'affiliate'], true)
        )) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token ini tidak memiliki izin untuk membuat booking pelanggan.',
            ], 403);
        }

        $companyId = (int) ($actor->company_id ?: 1);

        // Validasi data yang masuk
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'area' => 'nullable|string|max:255',
            'registration_date' => 'nullable|date',
            'sales_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('users', 'id')->where(fn ($q) => $q->where('company_id', $companyId)),
            ],
            'package_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('internet_packages', 'id')->where(fn ($q) => $q->where('company_id', $companyId)),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data tidak valid',
                'errors' => $validator->errors()
            ], 422);
        }

        // Simpan data pelanggan baru dengan status 'booking' (dengan retry jika terjadi bentrokan kode bersamaan)
        $maxRetries = 5;
        $customer = null;
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $customer = Customer::create([
                    'company_id' => $companyId,
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'area' => $request->area,
                    'registration_date' => $request->registration_date,
                    'sales_id' => $request->sales_id,
                    'package_id' => $request->package_id,
                    'status' => 'booking',
                ]);
                break;
            } catch (\Illuminate\Database\UniqueConstraintViolationException | \Illuminate\Database\QueryException $e) {
                if (str_contains($e->getMessage(), 'customers_customer_code_unique') && $attempt < $maxRetries) {
                    continue;
                }
                throw $e;
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data booking berhasil ditambahkan',
            'data' => $customer
        ], 201);
    }
}
