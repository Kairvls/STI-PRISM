<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemCategory extends Model
{
    protected $table = 'equipment_categories_table';

    protected $primaryKey = 'equipment_category_id';

    public $timestamps = false;

    protected $guarded = [];

    public function subcategories()
    {
        return $this->hasMany(
            ItemSubCategory::class,
            'item_category_id',
            'equipment_category_id'
        );
    }

    public function getItemCategoryIdAttribute()
    {
        return $this->attributes['equipment_category_id'] ?? null;
    }

    public function getItemCategoryNameAttribute()
    {
        return $this->attributes['equipment_category_name'] ?? '';
    }

    public function getItemCategoryDescriptionAttribute()
    {
        return $this->attributes['equipment_category_description'] ?? null;
    }

    public function getItemCategoryStatusAttribute()
    {
        return $this->attributes['equipment_category_status'] ?? 'Active';
    }
}
