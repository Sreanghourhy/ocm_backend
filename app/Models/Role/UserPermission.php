<?php

namespace App\Models\Role;

use Illuminate\Database\Eloquent\Model;

class UserPermission extends Model
{
    protected $fillable = [
        'user_id' , 'permission_id' 
    ];

    public function user(){
        return $this->belongsTo( \App\Models\User::class, 'user_id', 'id');
    }
    public function permissions(){
        return $this->belongsTo( \App\Models\Permission::class, 'user_id', 'id');
    }
}
