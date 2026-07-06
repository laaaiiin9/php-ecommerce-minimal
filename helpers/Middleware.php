<?php

class Middleware {

    public function __construct($role, $required_role) {
        if ($role != $required_role) {
            header("Location: login.php");
            exit;
        }
    }

}