<?php
use App\Http\Controllers\Api\AuthenticationCenter\Role\UserPermissionController;

/** Officer SECTION */
Route::group([
  'prefix' => 'userpermission' ,
  'middleware' => 'auth:api'
  ], function() {
    Route::get('',[UserPermissionController::class,'index']);
    Route::post('',[UserPermissionController::class,'togglePermission']);

});