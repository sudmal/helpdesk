<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
        $data['slug'] = $this->uniqueSlug($data['name']);
        Department::create($data);
        return back()->with('success', 'Отдел добавлен');
    }

    // slug -- внутренний идентификатор (уникальный NOT NULL в БД), нигде не показывается
    // пользователю -- бейджи читают color/short_name, не slug. Генерируется только при
    // создании, при переименовании не меняется.
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'dept';
        $slug = $base;
        $i = 2;
        while (Department::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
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
