<?php

namespace App\Http\Controllers\API;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Validator;
use Auth;
use App\User;
use App\location;
use App\style;
use App\posts;
use App\post_categories;
use App\post_colors;
use App\post_locations;
use App\post_sizes;
use App\recent_postview;
use App\user_coin_transactions;
use App\messages;
use App\reviews;
use App\user_saved_searches;
use App\user_notifications;
use App\user_favourite_posts;
use App\user_post_promotion_logs;
use App\category;
use App\size;
use App\color;
use App\ProductVariant;
use App\Services\PostSaleService;
use DB;
use Illuminate\Support\Facades\Log;


class PostController extends APIResponseController {

    public function create(Request $request)
    {
        $all = $request->all();
        $group_id = Auth::user()->role_id;
    
        if($group_id == 3){        
            $validator = Validator::make($all, [
                'brand_id' => 'required|numeric',
                'gender_id' => 'required|numeric',
                'categories' => 'required|string|max:255',
                'sizes' => 'nullable|string|max:255',
				// 'condition_id' => 'required|numeric',
                'colors' => 'required|string|max:255',
                'title' => 'required|string|max:255',
                'description' => 'nullable|string|max:5000',
                //'locations' => 'required|string|max:255',
                'price_type' => 'required|numeric',
                'price' => 'required|numeric|gt:0',
                'image' => 'required|array|max:9',
                'image.*' => 'required|image|mimes:png,jpeg,jpg|max:5120',
                'video' => 'nullable|array|max:2',
                'video.*' => 'nullable|file|mimes:flv,mp4,avi,wmv,3gp,mkv|max:15360',
            ]);
        }else{
            $validator = Validator::make($all, [
                'brand_id' => 'required|numeric',
                'gender_id' => 'required|numeric',
                'categories' => 'required|string|max:255',
                'sizes' => 'nullable|string|max:255',
                'condition_id' => 'required|numeric',
                'colors' => 'required|string|max:255',
                'title' => 'required|string|max:255',
                'description' => 'nullable|string|max:5000',
                //'locations' => 'required|string|max:255',
                'price_type' => 'required|numeric',
                'price' => 'required|numeric|gt:0',
                'image' => 'required|array|max:9',
                'image.*' => 'required|image|mimes:png,jpeg,jpg|max:5120',
                'video' => 'nullable|array|max:2',
                'video.*' => 'nullable|file|mimes:flv,mp4,avi,wmv,3gp,mkv|max:15360',
            ]);            
        }
        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{

            $images = [];
            if(isset($all['image']) && !empty($all['image'])){
                foreach($all['image'] as $key => $value){
                    array_push($images,UploadImage($value,'post_images','posts'));
                }
            }

            $videos = [];
            if(isset($all['video']) && !empty($all['video'])){
                foreach($all['video'] as $key => $value){
                    array_push($videos,UploadVideo($value,'post_videos','posts'));
                }
            }

            $post = posts::create([
                'user_id' => Auth::user()->id,
                'brand_id' => $all['brand_id'],
                'gender_id' => $all['gender_id'],
                'categories' => $all['categories'],
                'sizes' => $all['sizes'] ?? 0,
                'colors' => $all['colors'],
                //'locations' => $all['locations'],
                'style_id' => $all['style'],
    //            'condition_id' => $all['condition_id'],
                'condition_id' => ($group_id ==3)?125:$all['condition_id'],    
                'title' => $all['title'],
                'description' => $all['description'] ?? null,
                'price_type' => $all['price_type'],
                'price' => $all['price'],
                'images' => implode(',',$images),
                'videos' => !empty($videos) ? implode(',',$videos) : null,
                'product_url' => (isset($all['product_url']))?$all['product_url']:null,
            ]);
			
			$this->notifySavedSearchUsers($post);
            if(isset($all['categories']) && !empty($all['categories'])){
                $data = [];
                foreach(explode(',',$all['categories']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'category_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_categories::insert($data);
            }

           if(isset($all['sizes']) && !empty($all['sizes'])){
                $data = [];
                foreach(explode(',',$all['sizes']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'size_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_sizes::insert($data);
            } 

            if(isset($all['colors']) && !empty($all['colors'])){
                $data = [];
                foreach(explode(',',$all['colors']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'color_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_colors::insert($data);
            }


			if (!empty($all['latitude']) && !empty($all['longitude'])) {
				$locationArr = [
					'appuser_id' => Auth::user()->id,
					'address' => $all['address'] ?? null,
					'city' => $all['city'] ?? null,
					'area' => $all['area'] ?? null,
					'postal_code' => $all['postal_code'] ?? null,
					'latitude' => $all['latitude'] ?? null,
					'longitude' => $all['longitude'] ?? null
				];
				//echo "<pre>";print_r($locationArr);exit;
				$last_location = location::create($locationArr);
				$last_location->save(); 

		//	echo $last_location->id;exit;
				
                $data = [
                        'post_id' => $post->id,
                        'location_id' => $last_location->id,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')                    
                    ];                
                $getlocation = post_locations::create($data);               
                $getlocation->save();
                
                $post->locations = $last_location->id;
                $post->save();
            }
						

            $getTotalPostCount = posts::where('user_id',Auth::user()->id)->count();
       

            // first get all nearst users of particular post
            $p_location = $post->locations()->where([['is_active',1],['is_delete',0]])->orderby('id','desc')->first();

            $postlocation = location::where('id',$p_location->location_id)->select('id','address','city','area','postal_code','latitude','longitude')->first();
            $blockedUsers = Auth::user()->listUserBlocked()->pluck('user_id')->toArray();
            $blockedByUsers = Auth::user()->getBlockedUsers()->pluck('blocked_user_id')->toArray();
            $blockUserList = array_merge($blockedUsers,$blockedByUsers);
            
            $postNearstUsers = \DB::table('users')->select('users.*', DB::raw("6371 * acos(cos(radians(" . $postlocation->latitude . ")) * cos(radians(location.latitude)) * cos(radians(location.longitude) - radians(" . $postlocation->longitude . ")) + sin(radians(" .$postlocation->latitude. ")) * sin(radians(location.latitude))) AS distance"))
                ->join('location','users.id','=','location.appuser_id')
                ->where([['location.is_active',1],['location.is_delete',0],['location.is_default',1]])->whereNotIn('users.id', $blockUserList)
                ->groupby('users.id')->having('distance','<=',50)->pluck('id')->toArray();
                    
     
            
            $postNearstUsers = implode(",",$postNearstUsers);
            $sizes = explode(',',$post->sizes);
            $sizes = implode('|',$sizes);      
            $conditionId = $post->condition_id;

            $brandId = $post->brand_id;
            $categories = explode(',', $post->categories);
            // $categories = implode('|', $categories);
            $finalArray = category::whereDoesntHave('childCategories')->wherein('id',$categories)->where([['is_active',1],['is_delete',0]])->pluck('id')->toArray();            
            $categories = implode('|', $finalArray);            
            $colors = explode(',', $post->colors);
            $colors = implode('|', $colors); 
            $userid = Auth::user()->id;
            $priceFrom = $post->price;
            $priceTo = $post->price;
            $roleId = $post->user->role_id;

            $this->SearchResultUpdate($post);
            //dd($post);
            $res = [];;
			$res = posts::getAPIPostDetails($post->id);

            return $this->SendResponse($res, 'Post created successfully', 200);

        }catch(\Exception $e){
            return $this->SendResponse($e, $e->getMessage(), 500);
        }
    }

    public function update(Request $request)
    {
        $all = $request->all();
        $group_id = Auth::user()->role_id;
     
 Log::info('Update API Request', [
        'url'        => $request->fullUrl(),
        'method'     => $request->method(),
        'headers'    => $request->headers->all(),
        'input'      => $request->except(['image', 'video']), // All form fields except files
        'all'        => $request->all(),
        'raw_body'   => $request->getContent(),
        'files'      => [],
    ]);
   
        if($group_id == 3){
            $validator = Validator::make($all, [
                'post_id' => 'required|numeric',
                'brand_id' => 'required|numeric',
                'gender_id' => 'required|numeric',
                'categories' => 'required|string|max:255',
                'sizes' => 'nullable|string|max:255',
//                'condition_id' => 'required|numeric',
                'colors' => 'required|string|max:255',
                'title' => 'required|string|max:255',
                'description' => 'nullable|string|max:5000',
                //'locations' => 'required|string|max:255',
                'price_type' => 'required|numeric',
                'price' => 'required|numeric',
                'deleted_image_ids' => 'nullable',
                'deleted_video_ids' => 'nullable',
                'image' => 'nullable|array|max:7',
                'image.*' => 'nullable|image|mimes:png,jpeg,jpg|max:5120',
                'video' => 'nullable|array|max:2',
                'video.*' => 'nullable|file|mimes:flv,mp4,avi,wmv,3gp,mkv|max:15360',
            ]);            
        }else{
            $validator = Validator::make($all, [
                'post_id' => 'required|numeric',
                'brand_id' => 'required|numeric',
                'gender_id' => 'required|numeric',
                'categories' => 'required|string|max:255',
                'sizes' => 'nullable|string|max:255',
                'condition_id' => 'required|numeric',
                'colors' => 'required|string|max:255',
                'title' => 'required|string|max:255',
                'description' => 'nullable|string|max:5000',
                //'locations' => 'required|string|max:255',
                'price_type' => 'required|numeric',
                'price' => 'required|numeric',
                'deleted_image_ids' => 'nullable',
                'deleted_video_ids' => 'nullable',
                'image' => 'nullable|array|max:7',
                'image.*' => 'nullable|image|mimes:png,jpeg,jpg|max:5120',
                'video' => 'nullable|array|max:2',
                'video.*' => 'nullable|file|mimes:flv,mp4,avi,wmv,3gp,mkv|max:15360',
            ]);            
        }

        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{

            $post = posts::where([['id',$all['post_id']],['user_id',Auth::user()->id]])->first();

            if(empty($post)){
                return $this->SendResponse(null, 'Invalid post id', 400);
            }
			
			// Existing image filenames from DB
			$dbImages = array_filter(explode(',', $post->images));

			// Files uploaded in this request
			$uploadedFiles = $request->file('image') ?? [];

			// Metadata sent from app
			$existingImages = $request->existing_images ?? [];
			$newImages = $request->images ?? [];

			$ordered = [];

			/**
			 * Existing images
			 */
			foreach ($existingImages as $existing) {
				$ordered[] = [
					'order' => (int)$existing['order'],
					'type'  => 'existing',
					'value' => $dbImages[array_search($existing['id'], $dbImages)] ?? $existing['id'],
				];
			}

			/**
			 * New uploaded images
			 */
			$fileIndex = 0;

			foreach ($newImages as $image) {

				if (!isset($uploadedFiles[$fileIndex])) {
					continue;
				}

				$ordered[] = [
					'order' => (int)$image['order'],
					'type'  => 'new',
					'value' => $uploadedFiles[$fileIndex],
				];

				$fileIndex++;
			}

			/**
			 * Sort by order
			 */
			usort($ordered, function ($a, $b) {
				return $a['order'] <=> $b['order'];
			});

			/**
			 * Final images
			 */
			$images = [];

			foreach ($ordered as $item) {

				if ($item['type'] == 'existing') {
					$images[] = $item['value'];
				} else {
					$images[] = UploadImage($item['value'], 'post_images', 'posts');
				}
			}
			  Log::info("Final Images", $images);

			
			/* $images =[];
            $images = explode(',',$post->images);
            if(isset($all['image']) && !empty($all['image'])){
                foreach($all['image'] as $key => $value){
                    array_push($images,UploadImage($value,'post_images','posts'));
                }
            } */

            $videos = explode(',',$post->videos);
            if(isset($all['video']) && !empty($all['video'])){
                foreach($all['video'] as $key => $value){
                    array_push($videos,UploadVideo($value,'post_videos','posts'));
                }
            }

            if(isset($all['deleted_image_ids']) && !empty($all['deleted_image_ids'])){
                $deletedImages = explode(',',$all['deleted_image_ids']);
                foreach($deletedImages as $key => $value){
                    foreach (array_keys($images, $value) as $key) {
                        unset($images[$key]);
                        DeleteImage($value);
                    }
                }
            }

            if(isset($all['deleted_video_ids']) && !empty($all['deleted_video_ids'])){
                $deletedVideos = explode(',',$all['deleted_video_ids']);
                foreach($deletedVideos as $key => $value){
                    foreach (array_keys($videos, $value) as $key) {
                        unset($videos[$key]);
                        DeleteVideo($value);
                    }
                }
            }

            $images = array_filter($images);
            $videos = array_filter($videos);

            $update = posts::find($all['post_id'])->update([
                'brand_id' => $all['brand_id'],
                'gender_id' => $all['gender_id'],
                'categories' => $all['categories'],
                'sizes' => $all['sizes'] ?? 0,
                'colors' => $all['colors'],
                //'locations' => (isset($all['locations']))?$all['locations']:null,
                'condition_id' => ($group_id == 3)?125:$all['condition_id'],
                'title' => $all['title'],
                'description' => $all['description'] ?? null,
                'price_type' => $all['price_type'],
                'price' => $all['price'],
                'style_id' => $all['style'],
                'images' => !empty($images) ? implode(',',$images) : null,
                'videos' => !empty($videos) ? implode(',',$videos) : null,
                'product_url' => (isset($all['product_url']))?$all['product_url']:null,
            ]);

            if(isset($all['categories']) && !empty($all['categories'])){
                $data = [];
                post_categories::where('post_id',$all['post_id'])->delete();
                foreach(explode(',',$all['categories']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'category_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_categories::insert($data);
            }

            if(isset($all['sizes']) && !empty($all['sizes'])){
                $data = [];
                post_sizes::where('post_id',$all['post_id'])->delete();
                foreach(explode(',',$all['sizes']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'size_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_sizes::insert($data);
            }

            if(isset($all['colors']) && !empty($all['colors'])){
                $data = [];
                post_colors::where('post_id',$all['post_id'])->delete();
                foreach(explode(',',$all['colors']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'color_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                post_colors::insert($data);
            }

            if(isset($all['locations']) && !empty($all['locations'])){
                $data = [];
                post_locations::where('post_id',$all['post_id'])->delete();
                foreach(explode(',',$all['locations']) as $key => $value){
                    array_push($data,[
                        'post_id' => $post->id,
                        'location_id' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                }
                $updatedLocation =post_locations::insert($data);

            }
            
            if(isset($all['latitude']) && $all['latitude'] !="" && isset($all['longitude']) && $all['longitude'] !=""){
                    $locationArr = [
                        'appuser_id' => Auth::user()->id,
                        'address' => $all['address'] ?? null,
                        'city' => $all['city'] ?? null,
                        'area' => $all['area'] ?? null,
                        'postal_code' => $all['postal_code'] ?? null,
                        'latitude' => $all['latitude'] ?? null,
                        'longitude' => $all['longitude'] ?? null
                    ];
                    $last_location = location::create($locationArr);
                    $last_location->save();                    
                    $update = posts::find($all['post_id'])->update([
                        'locations' => $last_location->id,
                    ]);                    
                $data = [
                        'post_id' => $post->id,
                        'location_id' => $last_location->id,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')                    
                    ];                
                post_locations::insert($data);                              
                $post->locations = $last_location->id;
                $post->save();
            }   

            if(isset($all['locations']) && $all['locations'] !==''){
				 $d = json_decode($all['locations']);
                    $locationArr = [
                        'appuser_id' => Auth::user()->id,
                        'address' => $d->address,
                        'city' => $d->city ,
                        'area' => $d->area ,
                        'postal_code' => $d->postal_code ,
                        'latitude' => $d->latitude ,
                        'longitude' => $d->longitude
                    ];
					//echo "<pre>";print_r($locationArr);exit;
                    $last_location = location::create($locationArr);
                    $last_location->save();   
					$update = posts::find($all['post_id'])->update([
                        'locations' => $last_location->id,
                    ]); 					
                $data = [
                        'post_id' => $post->id,
                        'location_id' => $last_location->id,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')                    
                    ];                
                $getlocation = post_locations::create($data);               
                $getlocation->save();
                
                $post->locations = $last_location->id;
                $post->save();
            }			

            // if price is update and new price is lower than previous than we will send notification            
            $newPost = posts::find($all['post_id']);
            if($newPost->price_type == 1 && $all['price'] < $post->price){ 
               $getWhishlistedUsers = user_favourite_posts::where([
							['is_active', 1],
							['is_delete', 0],
							['post_id', $all['post_id']]
						])
						->where('user_id', '!=', $post->user_id)   // ✅ exclude post owner
						->groupBy('user_id')
						->get();
                foreach($getWhishlistedUsers as $watchlist){  
                    user_notifications::create([
                        'type' => 'WATCHLIST_PRICE_DROP',
                        'user_id' => $watchlist->user_id,
                        'resource_id' => $watchlist->post_id,
                        'title' => 'Price Drop'
                    ]);
                    SendFirebaseNotification('Price Drop','A favorite post has dropped in price.',getUsersFCMTokens($watchlist->user_id),['post_id' => $watchlist->post_id,'type' => 'WATCHLIST_PRICE_DROP']);
                }                
            }
            
            $this->SearchResultUpdate($post);
            $res = posts::getAPIPostDetails($post->id);

            return $this->SendResponse($res, 'Post updated successfully', 200);

        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function details(Request $request)
    {
        $all = $request->all();
        $validator = Validator::make($all, [
            'post_id' => 'required|numeric',
        ]);
        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{
            $post = posts::find($all['post_id']);
			//echo "<pre>";print_r($post);exit;
			if(Auth::user()){
				recent_postview::create(['user_id' => Auth::user()->id,'post_id'=> $post->id]);
				if(Auth::user()->id != $post->user_id){
					posts::find($post->id)->update(['post_views' => $post->post_views + 1]);
					
				}
			}
			
            if(isset($all['m__test'])){
				//  dd($post->locations);
            }
            $res = posts::getAPIPostDetails($all['post_id']);
			//echo "<pre>";print_r($res);exit;
            if(isset($all['m__test'])){
							

			
            // first get all nearst users of particular post
            $p_location = $post->locations()->where([['is_active',1],['is_delete',0]])->orderby('id','desc')->first();
           // dd($p_location);

            $postlocation = location::where('id',$p_location->location_id)->select('id','address','city','area','postal_code','latitude','longitude')->first();
           $postNearstUsers = \DB::table('users')
				->select(
					'users.id',
					DB::raw("6371 * acos(
						cos(radians(" . $postlocation->latitude . ")) 
						* cos(radians(location.latitude)) 
						* cos(radians(location.longitude) - radians(" . $postlocation->longitude . ")) 
						+ sin(radians(" . $postlocation->latitude . ")) 
						* sin(radians(location.latitude))
					) AS distance")
				)
				->join('location', 'users.id', '=', 'location.appuser_id')
				->where([
					['location.is_active', 1],
					['location.is_delete', 0],
					['location.is_default', 1],
				])
				->groupBy('users.id')
				->having('distance', '<=', 50)
				->pluck('users.id')
				->toArray();
            $postNearstUsers = implode(",",$postNearstUsers);
            $sizes = explode(',',$post->sizes);
            $sizes = implode('|',$sizes);      
            $conditionId = $post->condition_id;
            $brandId = $post->brand_id;
            $styleId = $post->style;
            $categories = explode(',', $post->categories);
            $categories = implode('|', $categories);
            $colors = explode(',', $post->colors);
            $colors = implode('|', $colors);
            $userid = Auth::user()->id;
            $priceFrom = ($post->price_from !=null)?$post->price_from:0;
            $priceTo = ($post->price_to !=null)?$post->price_to:0;
            $roleId = $post->user->role_id;
            
            $searchResult = 'SELECT * FROM user_saved_searches 
			WHERE 
				is_active = 1 
				AND is_delete = 0 
				AND gender_id = ' . $post->gender_id . ' 
				AND user_id IN(' . $postNearstUsers . ') 
				AND (
					(sizes IS NOT NULL AND CONCAT(",", sizes, ",") REGEXP ",(' . $sizes . '),") 
					OR sizes IS NULL
				)
				AND (
					(categories IS NOT NULL AND CONCAT(",", categories, ",") REGEXP ",(' . $categories . '),") 
					OR categories IS NULL
				)
				AND (
					(brand_id IS NOT NULL AND brand_id = ' . $brandId . ') 
					OR brand_id IS NULL
				)
				AND (
					(colors IS NOT NULL AND CONCAT(",", colors, ",") REGEXP ",(' . $colors . '),") 
					OR colors IS NULL
				)
				AND (
					(condition_id IS NOT NULL AND condition_id = ' . $conditionId . ') 
					OR condition_id IS NULL
				)
				AND (
					(seller IS NOT NULL AND seller = ' . $roleId . ') 
					OR seller IS NULL
				)
				AND (
					(
						price_type = 1 
						AND price_from <= ' . $priceFrom . ' 
						AND price_to >= ' . $priceTo . '
					)
					OR price_type IN (2,3)
					OR price_type IS NULL
				)';
          //  echo $searchResult;exit;
        $savedSearches = \DB::select(\DB::raw($searchResult));
        $savedSearches = collect($savedSearches);
        //dd($savedSearches);
            if($savedSearches->count() > 0){
                foreach($savedSearches as $search){
                    //dd($search);
                    // if user has not distance than default consider as 50, and find the distance from particular post to users distance, if user contain within distance than notify user for that post
                    $makeDistance = 50;
                    if ($search->distance != 0) {
                        $makeDistance = $search->distance;
                    }
                    $getSaveSearchLocation = \DB::table('users')->select('users.*', DB::raw("6371 * acos(cos(radians(" . $postlocation->latitude . ")) * cos(radians(location.latitude)) * cos(radians(location.longitude) - radians(" . $postlocation->longitude . ")) + sin(radians(" . $postlocation->latitude . ")) * sin(radians(location.latitude))) AS distance"))
                        ->join('location', 'users.id', '=', 'location.appuser_id')
                        ->where([['location.is_active', 1], ['location.is_delete', 0], ['location.is_default', 1], ['users.id', $search->user_id]])
                        ->having('distance', '<=', $makeDistance)->first();
                    if (!$getSaveSearchLocation) {
                        continue;
                    }
                    
                    \Log::debug('before send '.$search->id.' - '.$search->user_id);                        
                    if($search->user_id != Auth::user()->id){
                    \Log::debug('sending to ntofi search '.$search->id.' - '.$search->user_id);                            
                        user_notifications::create([
                            'type' => 'SAVED_SEARCH_ALERT',
                            'user_id' => $search->user_id,
                            'resource_id' => $post->id,
                            'resource_id_two' => $search->id,
                            'title' => 'Saved Search'
                        ]);
                        $_getUser = User::with('notificationSetting')->find($search->user_id);
                        if($_getUser && $_getUser->notificationSetting && $_getUser->notificationSetting->is_save_search == 1){                                         
                            SendFirebaseNotification('Save Search','New post added in your saved search.',getUsersFCMTokens($search->user_id),['post_id' => $post->id, 'save_search_id' => $search->id, 'type' => 'SAVED_SEARCH_ALERT','u_id' => $search->id]);                     
                        }                            
                    }
                }
            }
            }
            return $this->SendResponse($res, 'Success', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function delete(Request $request)
    {
        $all = $request->all();

        $validator = Validator::make($all, [
            'post_id' => 'required|numeric',
        ]);
        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{
            
            $check = posts::where([['user_id',Auth::user()->id],['id',$all['post_id']],['is_active',1],['is_delete',0]])->orderby('id','desc')->first();

            posts::where('id',$all['post_id'])->delete();

            return $this->SendResponse(null, 'Post deleted successfully.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function DeleteImage(Request $request)
    {
        $all = $request->all();

        $validator = Validator::make($all, [
            'post_id' => 'required|numeric',
            'image_id' => 'required|numeric',
        ]);
        //echo "<pre>";print_r($all);exit;
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{
            
            $post = posts::where('id',$all['post_id'])->first();
			$images = explode(',', $post->images); // Convert string to array
			$images = array_filter($images, fn($image) => $image !== $all['image_id']);
			$post->images = implode(',', $images); // Convert array back to string
			$post->save(); // Save to DB

            return $this->SendResponse(null, 'Image deleted successfully.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function sold(Request $request)
    {
        $all = $request->all();

        $validator = Validator::make($all, [
            'post_id' => 'required|numeric',
        ]);
        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{
            
            $check = posts::where([['user_id',Auth::user()->id],['id',$all['post_id']],['is_active',1],['is_delete',0]])->orderby('id','desc')->first();

            if(empty($check)){
                return $this->SendResponse(null, 'Invalid post id', 400);
            }

            // same code as a store purchase: is_sold, sold_at and the "sold three items" coins
            PostSaleService::markSold($check);

            return $this->SendResponse(null, 'Item sold successfully.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function changeType(Request $request)
    {
        $all = $request->all();

        $validator = Validator::make($all, [
            'post_id' => 'required|numeric',
            'type' => 'required|numeric|min:1|max:5',
            'sale_price' => 'nullable|required_if:type,4|numeric'
        ]);
        
        if ($validator->fails()) {
            return $this->SendResponse(null, $validator->messages()->first(), 400);
        }

        try{
            
            $check = posts::where([['user_id',Auth::user()->id],['id',$all['post_id']],['is_active',1],['is_delete',0]])->orderby('id','desc')->first();

            if(empty($check)){
                return $this->SendResponse(null, 'Invalid post id', 400);
            }

            $expireDate = null;
            $type = null;

            if($all['type'] == 1){

                if(!empty(config('constants.POST_TOP_PICK_DAYS'))){
                    $expireDate = date('Y-m-d H:i:s',strtotime('+'.config('constants.POST_TOP_PICK_DAYS').' days'));
                }
                $type = 1;
                $update = ['is_toppick' => 1, 'top_pick_expire_at' => $expireDate];
                $coin = config('constants.POST_TOP_PICK_COIN');
                $description = 'Top picks';
            }elseif($all['type'] == 2){
                if(!empty(config('constants.POST_BUMP_DAYS'))){
                    $expireDate = date('Y-m-d H:i:s',strtotime('+'.config('constants.POST_BUMP_DAYS').' days'));
                }
                $type = 2;
                $update = ['is_bump' => 1,'bump_expire_at' => $expireDate];
                $coin = config('constants.POST_BUMP_COIN');
                $description = 'Bump';
            }elseif($all['type'] == 3){
                if(!empty(config('constants.POST_HIGHTLIGHT_DAYS'))){
                    $expireDate = date('Y-m-d H:i:s',strtotime('+'.config('constants.POST_HIGHTLIGHT_DAYS').' days'));
                }
                $type = 3;
                $update = ['is_hightlight' => 1,'hightlight_expire_at' => $expireDate];
                $coin = config('constants.POST_HIGHTLIGHT_COIN');
                $description = 'Highlight';
            }elseif($all['type'] == 4){
                if(!empty(config('constants.POST_SALE_DAYS'))){
                    $expireDate = date('Y-m-d H:i:s',strtotime('+'.config('constants.POST_SALE_DAYS').' days'));
                }
                $type = 4;
                $update = ['is_sale' => 1,'sale_price' => $all['sale_price'],'sale_expire_at' => $expireDate];
                $coin = config('constants.POST_SALE_COIN');
                $description = 'Sale';
            }elseif($all['type'] == 5){
                if(!empty(config('constants.POST_PROFILE_PROMOTE_DAYS'))){
                    $expireDate = date('Y-m-d H:i:s',strtotime('+'.config('constants.POST_PROFILE_PROMOTE_DAYS').' days'));
                }
                $type = 5;
                $update = ['is_profile_promote' => 1,'profile_promote_expire_at' => $expireDate];
                $coin = config('constants.POST_PROFILE_PROMOTE_COIN');
                $description = 'Profile Promote';
            }

            if(Auth::user()->coins < $coin){
                return $this->SendResponse(null, 'You dont have sufficient coins, please purchase coin to continue.', 400);
            }

            $openingBalance = Auth::user()->coins;
            $closingBalance = Auth::user()->coins - $coin;

            User::find(Auth::user()->id)->update(['coins' => $closingBalance]);

            user_coin_transactions::create([
                'type' => 'PROMOTE_POST',
                'user_id' => Auth::user()->id,
                'is_credit' => 0,
                'amount' => $coin,
                'opening_balance' => $openingBalance,
                'closing_balance' => $closingBalance,
                'resource_id' => $check->id,
                'description' => $description
            ]);

            if($all['type'] == 4){
                $getWhishlistedUsers = user_favourite_posts::where([['is_active',1],['is_delete',0],['user_id','!=',Auth::user()->id],['post_id',$check->id]])->groupby('user_id')->get();
                foreach($getWhishlistedUsers as $watchlist){
                    user_notifications::create([
                        'type' => 'WATCHLIST_PRICE_DROP',
                        'user_id' => $watchlist->user_id,
                        'resource_id' => $watchlist->post_id,
                        'title' => 'Price Drop'
                    ]);
                    $_getUser = User::with('notificationSetting')->find($watchlist->user_id);
                    if($_getUser && $_getUser->notificationSetting && $_getUser->notificationSetting->is_watchlist == 1){
                        SendFirebaseNotification('Price Drop','A favorite post has dropped in price.',getUsersFCMTokens($watchlist->user_id),['post_id' => $watchlist->post_id, 'type'=>'WATCHLIST_PRICE_DROP','u_id' =>$watchlist->user_id]);
                    }
                }
            }

            posts::find($check->id)->update($update);

            if(!empty($type)){
                user_post_promotion_logs::create([
                    'user_id' => Auth::user()->id,
                    'post_id' => $check->id,
                    'promotion_type' => $type
                ]);
            }

            return $this->SendResponse(null, 'Post promoted successfully.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function soldUserList(Request $request)
    {
        try{

            $all = $request->all();

            $validator = Validator::make($all, [
                'post_id' => 'required|numeric',
            ]);
            
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 400);
            }

            $getSenders = messages::where([['post_id',$all['post_id']],['sender_user_id','!=',Auth::user()->id]])->groupby('sender_user_id')->pluck('sender_user_id')->toarray();
            $getReceivers = messages::where([['post_id',$all['post_id']],['receiver_user_id','!=',Auth::user()->id]])->groupby('receiver_user_id')->pluck('receiver_user_id')->toarray();

            $finalUsers = array_unique(array_merge($getSenders,$getReceivers));

            $users = User::wherein('id',$finalUsers)->where([['is_active',1],['is_delete',0]])->get();

            $data = [];
            foreach($users as $user){
                array_push($data,[
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'photo' => ($user->photo !=null)?ResizeImage($user->photo,500,500):null,
                    'avg_review' => $user->reviews()->avg('rating'),
                    'total_posts' => $user->posts()->where([['is_active',1],['is_delete',0]])->count(),
                    'location' => $user->locations()->where([['is_active',1],['is_delete',0],['is_default',0]])->select('id','address','city','area','postal_code','latitude','longitude')->orderby('id','desc')->first()
                ]);
            }

            $post = posts::find($all['post_id']);

            $res['total_sold_items'] = posts::where([['user_id',Auth::user()->id],['is_sold',1]])->count();
            $res['post'] = [
                'id' => $post->id,
                'name' => $post->title,
                'brand_name' => $post->brand->name ?? null,
                'photo' => posts::getImages($post->images,true),
                'size' => posts::getSize($post->sizes,true),
                'price' => $post->price,
                'price_type' => $post->price_type
            ];

            $res['user_list'] = $data;

            return $this->SendResponse($res, 'Success', 200);

        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    } 

    // public function soldPostToUser(Request $request)
    // {
    //     try{

    //         $all = $request->all();

    //         $validator = Validator::make($all, [
    //             'post_id' => 'required|numeric',
    //             'user_id' => 'required|numeric'
    //         ]);
            
    //         if ($validator->fails()) {
    //             return $this->SendResponse(null, $validator->messages()->first(), 400);
    //         }

    //         $post = posts::where([['user_id',Auth::user()->id],['id',$all['post_id']]])->first();

    //         if(empty($post)){
    //             return $this->SendResponse(null, 'Invalid post id', 400);
    //         }

    //         // if($post->is_sold == 0){
    //         //     return $this->SendResponse(null, 'Post is not sold yet.', 400);
    //         // }

    //         posts::find($all['post_id'])->update(['sold_user_id' => $all['user_id']]);

    //         $user = User::find($all['user_id']);

    //         $res = [];
    //         $res['user'] = [
    //             'id' => $user->id,
    //             'name' => $user->name,
    //             'username' => $user->username,
    //             'photo' => ResizeImage($user->photo,500,500),
    //             'avg_review' => $user->reviews()->avg('rating'),
    //             'total_posts' => $user->posts()->where([['is_active',1],['is_delete',0]])->count(),
    //             'location' => $user->locations()->where([['is_active',1],['is_delete',0],['is_default',0]])->select('id','address','city','area','postal_code','latitude','longitude')->orderby('id','desc')->first()
    //         ];

    //         $res['post'] = [
    //             'id' => $post->id,
    //             'name' => $post->title,
    //             'brand_name' => $post->brand->name ?? null,
    //             'photo' => posts::getImages($post->images,true),
    //             'size' => posts::getSize($post->sizes,true),
    //             'price' => $post->price,
    //             'price_type' => $post->price_type
    //         ];

    //         return $this->SendResponse($res, 'Success', 200);

    //     }catch(\Exception $e){
    //         return $this->SendResponse(null, $e->getMessage(), 500);
    //     }
    // }
    
    public function SearchResultUpdate(posts $post)
	{
		$post = posts::with('sizes','gender','brand','condition')->find($post->id);

		if (!$post) {
			return null;
		}

		$get_categories = !empty($post->categories)
			? explode(',', $post->categories)
			: [];

		$finalArray = category::whereDoesntHave('childCategories')
			->whereIn('id', $get_categories)
			->where([['is_active',1],['is_delete',0]])
			->pluck('name','id')
			->first();

		$sizeId = !empty($post->sizes) ? explode(',', $post->sizes) : [];
		$colorId = !empty($post->colors) ? explode(',', $post->colors) : [];

		$sizeName = !empty($sizeId)
			? size::whereIn('id', $sizeId)->pluck('name')->toArray()
			: [];

		$colorName = !empty($colorId)
			? color::whereIn('id', $colorId)->pluck('name')->toArray()
			: [];

		// ✅ SAFE RELATION ACCESS
		$post->search_gender    = optional($post->gender)->name ?? '';
		$post->search_brand     = optional($post->brand)->name ?? '';
		$post->search_category  = $finalArray ?? '';
		$post->search_size      = implode(",", $sizeName);
		$post->search_condition = optional($post->condition)->name ?? '';
		$post->search_color     = implode(",", $colorName);

		$post->save();

		return $post;
	}

    public function calculateOrderAmount(array $items): int {
		// Calculate the order total on the server to prevent
		// people from directly manipulating the amount on the client
		$total = 0;
		foreach($items as $item) {
		  $total += $item->amount;
		}
		return $total;
	}
   
	public function createPaymentIntent(Request $request){
		$all = $request->all();
		$post = posts::where([['id',$all['post_id'] ?? 0]])->first();
		$variant = ProductVariant::where('shopify_variant_id',$all['variant_id'] ?? 0)->first();

		// no payment for an item that has sold (or a size with no stock left)
		$unavailable = PostSaleService::unavailableReason($post, $all['variant_id'] ?? null);
		if ($unavailable !== null || !$variant) {
			return $this->SendResponse(null, $unavailable ?? 'This size is no longer available.', 409);
		}
		
		//$user_id = Auth::user()->id;
		$user_id = 2;
		$location = location::where([['appuser_id',$user_id]])->orderBy('id','desc')->first();
		$address = explode(',', $location->address);
		//echo "<pre>";print_r($address);exit;
		$country = $address[count($address)-1];
		//$total_element = count($address)-2;
		//$post_code = $address[$total_element];
//echo "<pre>";print_r($_SERVER['DOCUMENT_ROOT'].'/vendor/stripe/stripe-php/init.php');
		require_once('/var/www/html/vendor/stripe/stripe-php/init.php');
//exit;

        $stripe =getStripeObject(); 

		header('Content-Type: application/json'); 

		try {
			// retrieve JSON from POST body
			$jsonStr = file_get_contents('php://input');
			$jsonObj = json_decode($jsonStr);
			$customer = $stripe->customers->create([
			  'name' => Auth::user()->name,
			  'email' => Auth::user()->email,
			]);
			
			// Create a PaymentIntent with amount and currency
			$paymentIntent = $stripe->paymentIntents->create([
				'amount' => $variant->price * 100,
				'currency' => 'cad',
				// In the latest version of the API, specifying the `automatic_payment_methods` parameter is optional because Stripe enables its functionality by default.
				'automatic_payment_methods' => [
				'enabled' => true,	
				  'allow_redirects' => 'never'			
					], 
				//'payment_method_types'=>['card'],	
				'setup_future_usage' => 'off_session',
				'customer' => $customer->id,
				//'payment_method' => $payment_method->id,
				'shipping'=> [
					  'name'=> Auth::user()->name,
					  'address'=> [
						'line1'=> $location->address,
						'city'=> $location->city,
						'postal_code'=> $location->postal_code,
						'state'=> $location->city,
						'country'=> $country,
					  ],
				],				
			]);

			$paymentIntent->pk = config('services.stripe.publishable');
			return json_encode($paymentIntent);
		} catch(Stripe_CardError $e) {
			  $error1 = $e->getMessage();
			} catch (Stripe_InvalidRequestError $e) {
			  // Invalid parameters were supplied to Stripe's API
			  $error2 = $e->getMessage();
			} catch (Stripe_AuthenticationError $e) {
			  // Authentication with Stripe's API failed
			  $error3 = $e->getMessage();
			} catch (Stripe_ApiConnectionError $e) {
			  // Network communication with Stripe failed
			  $error4 = $e->getMessage();
			} catch (Stripe_Error $e) {
			  // Display a very generic error to the user, and maybe send
			  // yourself an email
			  $error5 = $e->getMessage();
			} catch (Exception $e) {
			  // Something else happened, completely unrelated to Stripe
			  $error6 = $e->getMessage();
			}
    }	
	public function getPaymentIntent(Request $request){


		
        $stripe =getStripeObject(); 


		header('Content-Type: application/json');

		try {
			// retrieve JSON from POST body
			$jsonStr = file_get_contents('php://input');
			$jsonObj = json_decode($jsonStr);
			$customer = $stripe->customers->create([
			  'name' => Auth::user()->name,
			  'email' => Auth::user()->email,
			]);
			
			// Create a PaymentIntent with amount and currency
			$paymentIntent = $stripe->paymentIntents->retrieve('pi_3PzjLsH8pVCp4ycE1qHRVUqP',[]);


			return json_encode($paymentIntent);
		} catch(Stripe_CardError $e) {
			  $error1 = $e->getMessage();
			} catch (Stripe_InvalidRequestError $e) {
			  // Invalid parameters were supplied to Stripe's API
			  $error2 = $e->getMessage();
			} catch (Stripe_AuthenticationError $e) {
			  // Authentication with Stripe's API failed
			  $error3 = $e->getMessage();
			} catch (Stripe_ApiConnectionError $e) {
			  // Network communication with Stripe failed
			  $error4 = $e->getMessage();
			} catch (Stripe_Error $e) {
			  // Display a very generic error to the user, and maybe send
			  // yourself an email
			  $error5 = $e->getMessage();
			} catch (Exception $e) {
			  // Something else happened, completely unrelated to Stripe
			  $error6 = $e->getMessage();
			}
    }
	public function notifySavedSearchUsers($post)
	{
			$query = DB::table('user_saved_searches')
			->where('is_active', 1)->where('is_delete',0);
			if (!empty($post->categories)) {

				$categories = array_map('trim', explode(',', $post->categories));

				$query->where(function ($q) use ($categories) {
					foreach ($categories as $cat) {
						$q->whereRaw(
							'CONCAT(",", categories, ",") LIKE ?',
							['%,' . $cat . ',%']
						);
					}
				});
			}
			$query->where(function ($q) use ($post) {

			if (!empty($post->gender_id)) {
				$q->orWhere('gender_id', $post->gender_id);
			}

			if (!empty($post->brand_id)) {
				$q->orWhere('brand_id', $post->brand_id);
			}

			if (!empty($post->condition_id)) {
				$q->orWhere('condition_id', $post->condition_id);
			}

			

			if (!empty($post->sizes)) {
				$q->orWhereRaw("FIND_IN_SET(?, sizes)", [$post->sizes]);
			}

			if (!empty($post->colors)) {
				$q->orWhereRaw("FIND_IN_SET(?, colors)", [$post->colors]);
			}

			if (!empty($post->style_id)) {
				$q->orWhere('style', $post->style_id);
			}
		});

		$matchedSearches = $query->get();
		//echo "<pre>";print_r($matchedSearches);exit;
		 foreach ($matchedSearches as $search) {
			  $postCount = DB::table('posts')
				->where('is_active', 1)
				->where('is_delete', 0)

				->when($search->gender_id, fn($q) => $q->where('gender_id', $search->gender_id))
				->when($search->brand_id, fn($q) => $q->where('brand_id', $search->brand_id))
				->when($search->condition_id, fn($q) => $q->where('condition_id', $search->condition_id))

				->when($search->categories, function ($q) use ($search) {
					$q->whereRaw("FIND_IN_SET(categories, ?)", [$search->categories]);
				})

				->when($search->sizes, function ($q) use ($search) {
					$q->whereRaw("FIND_IN_SET(sizes, ?)", [$search->sizes]);
				})

				->when($search->colors, function ($q) use ($search) {
					$q->whereRaw("FIND_IN_SET(colors, ?)", [$search->colors]);
				})

				->count();

			DB::table('user_saved_searches')
				->where('id', $search->id)
				->update(['matched_product_count' => $postCount]); // 👈 your column

			user_notifications::create([
				'type' => 'SAVED_SEARCH_ALERT',
				'user_id' => $search->user_id,
				'resource_id' => $post->id,
				'resource_id_two'=>$search->id,
				'title' => 'New Product Added',
				'message' => 'New Product added to your saved search',
			]);  
			SendFirebaseNotification('Save Search','New post added in your saved search.',getUsersFCMTokens($search->user_id),['post_id' => $post->id, 'save_search_id' => $search->id, 'type' => 'SAVED_SEARCH_ALERT','u_id' =>$search->user_id]);
			
		} 
	}


    
}  
