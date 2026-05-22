<?php

namespace App\Http\Controllers\Api\AuthenticationCenter\Role;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Role\UserPermission;

class UserPermissionController extends Controller
{
    // Get All permission by user id
    public function index(Request $request){
        $user_id = isset($request->user_id) && $request->user_id !== "" && strlen($request->user_id) > 0 ? explode(',', $request->user_id) : false;
        
        if(!is_array($user_id) || empty($user_id)){
            return response()->json([
                'message' => 'សូមបញ្ជាក់គណីមន្ត្រី។'
            ], 500);
        }
        
        // If you have a direct user_permissions table
        $permissions = UserPermission::whereIn('user_id', $user_id)->get();
        
        // $permissions = UserPermission::whereIn('user_id', $user_id)
        //     ->join('permissions', 'user_permissions.permission_id', '=', 'permissions.id')
        //     ->select('user_permissions.*', 'permissions.name', 'permissions.slug', 'permissions.description')
        //     ->get();
        
        if($permissions->isEmpty()){
            return response()->json([
                'message' => 'No permissions found for the specified user(s).',
                'data' => []
            ], 200);
        }
        
        return response()->json([
            'message' => 'Permissions retrieved successfully.',
            'data' => $permissions
        ], 200);
    }


    // Update user permission
    public function togglePermission(Request $request){
        $user_id = $request->user_id;
        $permission_id = $request->permission_id;
        
        // Validate user input
        if(empty($user_id)){
            return response()->json([
                'message' => 'សូមបញ្ជាក់គណីមន្ត្រី'
            ], 400);
        }
        // Validate permission input
        if(empty($permission_id)){
            return response()->json([
                'message' => 'សូមបញ្ជាក់សិទ្ធិប្រើប្រាស់'
            ], 400);
        }
        
        // Check if permission exists in permission table
        $permission = \App\Models\Permission::where('id', $permission_id)->first(); // Use first() instead of get()
        
        if(!$permission){ // Check if permission doesn't exist
            return response()->json([
                'message' => 'សិទ្ធិមិនមានក្នុងប្រព័ន្ធ'
            ], 400);
        }
        
        // Find existing record
        $userPermission = UserPermission::where('user_id', $user_id)
            ->where('permission_id', $permission_id)
            ->first();
        
        if($userPermission){
            \DB::table('user_permissions')->where('user_id', $user_id)->where('permission_id', $permission_id)->delete();
            $action = 'removed';
        } else {
            \DB::table('user_permissions')->insert([
                'user_id' => $user_id,
                'permission_id' => $permission_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $action = 'added';
        }
        
        return response()->json([
            'message' => $action === 'added' ? 'Permission added successfully.' : 'Permission removed successfully.',
            'action' => $action,
            'user_id' => $user_id,
            'permission_id' => $permission_id,
            'permissions' => UserPermission::where('user_id', $user_id)->get(),

        ], 200);
    }
}
