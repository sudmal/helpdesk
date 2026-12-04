<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function store(Request $request)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'       => 'required|string|max:100|unique:departments,name',
            'short_name' => 'required|string|max:10',
            'color'      => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'sort_order' => 'nullable|integer',
        ]);
        Department::create($data);
        return back()->with('success', 'Отдел добавлен');
    }

    public function update(Request $request, Department $department)
    {
        $this->authorize('manage-settings');
        $data = $request->validate([
            'name'       => 'required|string|max:100|unique:departments,name,' . $department->id,
            'short_name' => 'required|string|max:10',
            'color'      => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
            'sort_order' => 'nullable|integer',
        ]);
        $department->update($data);
        return back()->with('success', 'Отдел обновлён');
    }

    public function destroy(Department $department)
    {
        $this->authorize('manage-settings');
        if ($department->users()->exists()) {
            return back()->withErrors(['department' => 'Нельзя удалить — есть пользователи с этим отделом. Сначала переназначьте их.']);
        }
        $department->delete();
        return back()->with('success', 'Отдел удалён');
    }
}
