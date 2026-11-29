<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('gross', 15, 2);
            $table->decimal('cra_relief', 15, 2)->default(0.00); // Consolidated Relief Allowance
            $table->decimal('taxable_income', 15, 2)->default(0.00);
            $table->decimal('paye', 15, 2)->default(0.00);
            $table->decimal('pension_employee', 15, 2)->default(0.00); // 8%
            $table->decimal('pension_employer', 15, 2)->default(0.00); // 10%
            $table->decimal('nhf', 15, 2)->default(0.00);
            $table->decimal('other_deductions', 15, 2)->default(0.00);
            $table->decimal('total_deductions', 15, 2)->default(0.00);
            $table->decimal('net', 15, 2);
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index(['employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
