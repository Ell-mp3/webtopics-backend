<?php

namespace App\Http\Controllers;

use App\Services\TurtleExporter;
use Illuminate\Http\Response;

class DataController extends Controller
{
    public function turtle(TurtleExporter $exporter): Response
    {
        return response($exporter->export(), 200, [
            'Content-Type' => 'text/turtle; charset=UTF-8',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}
