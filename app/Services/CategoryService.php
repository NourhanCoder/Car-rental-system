<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use App\Exceptions\DeletionNotAllowedException;


class CategoryService
{
    public function getAllCategories(): Collection
    {
        return Category::latest()->get();
    }


    public function createCategory(array $data): Category
    {
        $data['slug'] = Str::slug($data['name']);
        return Category::create($data);
    }

    public function updateCategory(Category $category, array $data): Category
    {
        $data['slug'] = Str::slug($data['name']);
        $category->update($data);
        return $category;
    }

    public function deleteCategory(Category $category): bool
    {
        if ($category->cars()->exists()) {
            throw new DeletionNotAllowedException(
                'This category still has cars. Move or delete them first.'
            );
        }
        
        return $category->delete();
    }
}