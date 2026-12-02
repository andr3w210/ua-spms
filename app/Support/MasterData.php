<?php

namespace App\Support;

use App\Models\Campus;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\ClassificationMapping;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Office;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;

class MasterData
{
    public static function types(): array
    {
        return [
            'campuses' => ['label' => 'Campuses', 'model' => Campus::class, 'fields' => [
                'name' => ['label' => 'Name'], 'address' => ['label' => 'Address', 'optional' => true],
            ]],
            'offices' => ['label' => 'Offices and colleges', 'model' => Office::class, 'fields' => [
                'campus_id' => ['label' => 'Campus', 'options' => Campus::class],
                'name' => ['label' => 'Name'],
                'responsibility_center_code' => ['label' => 'Responsibility center code', 'optional' => true],
            ]],
            'employees' => ['label' => 'Employees', 'model' => Employee::class, 'fields' => [
                'office_id' => ['label' => 'Office or college', 'options' => Office::class],
                'user_id' => ['label' => 'User account', 'options' => User::class, 'optional' => true, 'admin_only' => true],
                'employee_number' => ['label' => 'Employee number'],
                'name' => ['label' => 'Name'], 'position' => ['label' => 'Position', 'optional' => true],
            ]],
            'suppliers' => ['label' => 'Suppliers', 'model' => Supplier::class, 'fields' => [
                'name' => ['label' => 'Name'], 'address' => ['label' => 'Address', 'optional' => true],
                'contact_details' => ['label' => 'Contact details', 'optional' => true],
            ]],
            'funds' => ['label' => 'Funds and clusters', 'model' => Fund::class, 'fields' => [
                'code' => ['label' => 'Code'], 'name' => ['label' => 'Name'],
                'fund_cluster' => ['label' => 'Fund cluster'],
            ]],
            'accounts' => ['label' => 'UACS accounts', 'model' => ChartOfAccount::class, 'fields' => [
                'code' => ['label' => 'Code'], 'name' => ['label' => 'Name'],
            ]],
            'units' => ['label' => 'Units of measure', 'model' => Unit::class, 'fields' => [
                'name' => ['label' => 'Name'], 'abbreviation' => ['label' => 'Abbreviation'],
            ]],
            'categories' => ['label' => 'Categories', 'model' => Category::class, 'fields' => [
                'name' => ['label' => 'Name'],
                'type' => ['label' => 'Type', 'choices' => ['supplies' => 'Supplies', 'property' => 'Property']],
                'useful_life_months' => ['label' => 'PPE useful life (months)', 'optional' => true],
            ]],
            'classification-mappings' => ['label' => 'Classification mappings', 'model' => ClassificationMapping::class, 'order_by' => 'id', 'fields' => [
                'category_id' => ['label' => 'Category', 'options' => Category::class],
                'chart_of_account_id' => ['label' => 'UACS account', 'options' => ChartOfAccount::class],
                'classification' => ['label' => 'Item kind', 'choices' => ['supply' => 'Supply', 'property' => 'Property']],
            ]],
        ];
    }

    public static function get(string $type): array
    {
        $definition = self::types()[$type] ?? null;
        abort_if($definition === null, 404);

        return $definition;
    }
}
