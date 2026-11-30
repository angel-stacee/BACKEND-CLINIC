<?php

return [

      
                                                                               
                      
                                                                               
     
                                                                             
                                                                          
                                                                        
     
      

    'name' => env('APP_NAME', 'Laravel'),

      
                                                                               
                             
                                                                               
     
                                                                           
                                                                        
                                                                      
     
      

    'env' => env('APP_ENV', 'production'),

      
                                                                               
                            
                                                                               
     
                                                                          
                                                                       
                                                                     
     
      

    // Never expose stack traces, SQL statements, or environment details on a live site.
    // Local and testing environments can still opt in to debugging through APP_DEBUG.
    'debug' => env('APP_ENV') === 'production' ? false : (bool) env('APP_DEBUG', false),

      
                                                                               
                     
                                                                               
     
                                                                          
                                                                       
                                                                     
     
      

    'url' => env('APP_URL', 'http://localhost'),

      
                                                                               
                          
                                                                               
     
                                                                           
                                                                        
                                                                      
     
      

    'timezone' => 'UTC',

      
                                                                               
                                      
                                                                               
     
                                                                            
                                                                         
                                                                       
     
      

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

      
                                                                               
                    
                                                                               
     
                                                                             
                                                                          
                                                                        
     
      

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY', 'base64:iloJwlDVhlO5EYituRhUZIOjkNCrW3saOEqf5W4sNVU='),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

      
                                                                               
                             
                                                                               
     
                                                                            
                                                                         
                                                                       
     
                                        
     
      

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
