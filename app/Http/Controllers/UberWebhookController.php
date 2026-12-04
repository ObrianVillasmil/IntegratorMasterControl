<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\WebhookUber;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UberWebhookController extends Controller
{
    const ORDER_NOTIFICATION_TYPES = [
        'orders.notification',
        'delivery.state_changed',
        'orders.release',
        'orders.failed',
        'orders.fulfillment_issues.resolved',
        'order.fulfillment_issues.resolved'
    ];

    const ORDER_NOTIFICATION_FAILURE = ['orders.failure'];

    public function getNotification(Request $request) : Response
    {
        try {

            $signature = $request->headers->get('X-Uber-Signature');

            if(isset($signature) && $signature != ''){

                //info('integracion-uber: '. $request->__toString());

                $content = $request->getContent();
                $data = json_decode($content);

                if(isset($data->meta->user_id)){

                    $storeId = $data->meta->user_id;

                }else{

                    if(!isset($data->meta->order_id))
                        return response('',403);

                    $whkNotifcationRow = WebhookUber::where('data->meta->resource_id',$data->meta->order_id)->first();

                    if(!isset($whkNotifcationRow))
                        return response('',404);

                    $whkNotifcation = json_decode($whkNotifcationRow->data);
                    $storeId = $whkNotifcation->meta->user_id;

                }

                if(!isset($storeId))
                    throw new \Exception('No se ha encontrado el storeId en la bd para la petición '.$request->__toString());

                $company = Company::where('token',$storeId)->first();

                if(!isset($company))
                    return response('',404);

                $data->connect = $company->connect;

                $hmac = hash_hmac('sha256',$content,$company->signing_key_webhook_uber);

                if(hash_equals($signature,$hmac)){

                    if($data->event_type === 'orders.notification'){

                        //SI ES UN PEDIDO ENTRANDTE Y YA EXISTE EL EVENT_ID DE ESE PEDIDO RETORNA UN 200 PARA NO OCASIONAR PROBLEMAS EN UBER
                        $existEventOrder = WebhookUber::where('data->event_id', $data->event_id)
                        ->where(function($q) use($data){

                            if(isset($data->meta->resource_id))
                                $q->where('data->meta->resource_id', $data->meta->resource_id);

                        })->exists();

                        if($existEventOrder)
                            return response('',200);

                    }

                    $whu = WebhookUber::create(['data' => json_encode($data)]);

                    $data->webook_uber_id = $whu->id;
                    $data->store_id = $storeId;
                    $data->discount_type = $company->discount_type;

                    if(in_array($data->event_type,self::ORDER_NOTIFICATION_TYPES)){

                        UberNotificationController::orderNotification($data);

                    }else if(in_array($data->event_type,self::ORDER_NOTIFICATION_FAILURE)){

                        UberNotificationController::orderNotificationFailure($data);

                    }else{

                        info("integracion-uber: El event_type {$data->event_type} no esta en la lista de event_types");

                    }

                }else{

                    info('integracion-uber: El hash no coincide en la peticion a /integracion-uber: '. $request->__toString());
                    return response('',403);

                }

            }else{

                info('integracion-uber: No existe el header en la peticion desconcida a /integracion-uber: '. $request->__toString());
                return response('',403);

            }

            return response('',200);

        } catch (\Exception $e) {

            info('Error getNotification UBER: '.$e->getMessage().' '.$e->getLine().' '.$e->getFile());
            return response('',200);


        }

    }

}
