<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable { protected $table = 'users'; protected $fillable = ['username', 'password_hash', 'nama', 'role', 'anggota_id', 'pemasok_id', 'aktif']; protected $hidden = ['password_hash']; public function getAuthPassword() { return $this->password_hash; } }
