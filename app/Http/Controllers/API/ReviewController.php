<?php

namespace App\Http\Controllers\API;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Validator;
use Auth;
use App\reviews;
use App\user_reviews;
use App\posts;
use App\User;
use App\user_notifications;
use App\images;
use App\Services\ReviewService;
use App\Services\DuplicateReviewException;


class ReviewController extends APIResponseController {

    // Reviews list: published reviews only. Purchased tab (type 1) = reviews of the user as a buyer,
    // Sold tab (type 2) = as a seller. No item photos/names are sent for these rows.
    public function index(Request $request)
    {
        try{
            
            $all = $request->all();

            $validator = Validator::make($all, [
                'user_id' => 'required|numeric',
                'type' => 'required|numeric',
            ]);
            
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 400);
            }

            $published = function () use ($all) {
                return reviews::has('user')->has('reviewBy')
                    ->where('user_id', $all['user_id'])
                    ->where('status', 'published');
            };

            $reviews = $published()->with('reviewBy')
                        ->where('reviewed_role', $all['type'] == 1 ? 'buyer' : 'seller')
                        ->orderBy('created_at', 'desc')
                        ->paginate(config('constants.API_PER_PAGE_RECORDS'));
            
            $data = [];
            foreach($reviews as $review){
                array_push($data,[
                    'id' => $review->id,
                    'review_by' => $review->review_by,
                    'review_by_name' => ($review->reviewBy)?$review->reviewBy->name:null,
                    'review_by_photo' => ($review->reviewBy && $review->reviewBy->photo !=null)?ResizeImage($review->reviewBy->photo,500,500):'',
                    'rating' => (int) $review->rating,
                    'review' => $review->review ?? '',
                    // null for legacy reviews: the app then hides the badges
                    'punctuality' => $review->punctuality,
                    'communication' => $review->communication,
                    'honesty' => $review->honesty,
                    'created_at' => date('Y-m-d H:i:s',strtotime($review->created_at))
                ]);
            }

            $res['total_buyer_review'] = $published()->where('reviewed_role', 'buyer')->count();
            $res['total_seller_review'] = $published()->where('reviewed_role', 'seller')->count();

            $res['currentPage'] = $reviews->currentPage();
            $res['hasMorePages'] = $reviews->hasMorePages();
            $res['reviews'] = $data;

            return $this->SendResponse($res, 'Success', 200);

        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    // Rating screen, Done. The pair must be unlocked; one review per reviewer -> user, forever.
    // The review stays pending (hidden) until the other person reviews back or 7 days pass.
    public function create(Request $request)
    {
        try{
            $all = $request->all();
            $me = (int) Auth::id();
            if (!$me) {
                return $this->SendResponse(null, 'Please log in again.', 401);
            }

            $validator = Validator::make($all, [
                'user_id' => 'required|numeric',
                'post_id' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 422);
            }
            $userId = (int) $all['user_id'];

            if ($userId === $me) {
                return $this->SendResponse(null, "You can't review yourself.", 422);
            }
            if (!ReviewService::eligibility($me, $userId)) {
                return $this->SendResponse(null, 'Reviews are not unlocked for this user yet.', 422);
            }
            if (reviews::where('review_by', $me)->where('user_id', $userId)->exists()) {
                return $this->SendResponse(null, 'You have already reviewed this user.', 409);
            }

            // the app sends numbers as strings ("4"); both are accepted
            $values = Validator::make($all, [
                'rating' => 'required|integer|between:1,5',
                'punctuality' => 'required|integer|in:1,2,3',
                'communication' => 'required|integer|in:1,2,3',
                'honesty' => 'required|integer|in:1,2,3',
                'reviewed_role' => 'required|in:buyer,seller',
                'review' => 'nullable|string',
            ]);
            if ($values->fails()) {
                return $this->SendResponse(null, 'Please complete all ratings.', 422);
            }

            try {
                ReviewService::submitReview($me, $all);
            } catch (DuplicateReviewException $e) {
                return $this->SendResponse(null, 'You have already reviewed this user.', 409);
            }

            // an old "Rate Seller" reminder for this user/listing is no longer needed
            user_notifications::where([['type','RATE_SELLER'],['user_id',$me],['resource_id',$userId],['resource_id_two',$all['post_id']]])->update(['is_delete' => 1]);

            return $this->SendResponse([
                'review_status' => ReviewService::reviewStatus($me, $userId, null, $all['reviewed_role']),
            ], 'Thanks! Your review has been submitted.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    // "Who bought it?" list after marking an item sold: the selected buyer unlocks reviews for the pair.
    public function unlockSold(Request $request)
    {
        try{
            $all = $request->all();
            $me = (int) Auth::id();
            if (!$me) {
                return $this->SendResponse(null, 'Please log in again.', 401);
            }

            $validator = Validator::make($all, [
                'post_id' => 'required|numeric',
                'buyer_id' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 422);
            }

            $post = posts::find($all['post_id']);
            if (!$post || (int) $post->user_id !== $me) {
                return $this->SendResponse(null, 'You can only do this for your own listing.', 403);
            }
            $buyerId = (int) $all['buyer_id'];
            if ($buyerId === $me) {
                return $this->SendResponse(null, "You can't choose yourself as the buyer.", 422);
            }
            if (!User::where('id', $buyerId)->exists()) {
                return $this->SendResponse(null, 'This buyer could not be found.', 422);
            }

            $post->update(['sold_user_id' => $buyerId]);
            ReviewService::unlockPair($me, $buyerId, $post->id, 'sold');

            return $this->SendResponse([
                'review_status' => ReviewService::reviewStatus($me, $buyerId, $post->id, 'buyer'),
            ], 'Reviews unlocked', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function userPostDetails(Request $request)
    {
        try{
            $all = $request->all();

            $validator = Validator::make($all, [
                'user_id' => 'required|numeric',
                'post_id' => 'required|numeric'
            ]);
            
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 400);
            }

            $user = User::find($all['user_id']);
            $post = posts::find($all['post_id']);
            $userTypeName = 'User';
            if($user->role_id ==2){
            $userTypeName = 'Store';
            }elseif($user->role_id ==3){
            $userTypeName = 'Brand';
            }
            
            $res['user'] = [
                'id' => $user->id,
                'user_type' => $user->role_id,
                'user_type_name' => $userTypeName,                
                'name' => $user->name,
                'username' => $user->username,
                    'photo' => ($user->photo !=null)?ResizeImage($user->photo,500,500):null,
                'avg_review' => round($user->reviews()->where('status','published')->avg('rating'),2),
                'total_reviews' => $user->reviews()->where('status','published')->count(),
                'total_posts' => $user->posts()->where([['is_active',1],['is_delete',0]])->count(),
                'location' => $user->locations()->where([['is_active',1],['is_delete',0],['is_default',1]])->select('id','address','city','area','postal_code','latitude','longitude')->orderby('id','desc')->first()
            ];

            $res['post'] =  [
                'id' => $post->id,
                'name' => $post->title,
                'brand_name' => $post->brand->name ?? null,
                'photo' => posts::getImages($post->images,true),
                'size' => posts::getSize($post->sizes,true),
                'price' => $post->price,
                'price_type' => $post->price_type,
                'price_type_name' => ($post->priceType)?$post->priceType->name:null,
            ];

            // the app leaves the rating screen when my_review is not "none"
            $res['review_status'] = ReviewService::reviewStatus(Auth::id(), $user->id, $post->id);
    
            return $this->SendResponse($res, 'Success.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }

    public function listStoreReviews(Request $request)
    {
        try{
            
            $all = $request->all();

            $validator = Validator::make($all, [
                'user_id' => 'required|numeric',
            ]);
            
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 400);
            }

            $reviews = user_reviews::has('user')->has('reviewBy')
                        ->where('user_id',$all['user_id'])
                        ->orderBy('created_at', 'desc')
                        ->paginate(config('constants.API_PER_PAGE_RECORDS'));
            
            $data = [];
			
            foreach($reviews as $review){
                array_push($data,[
                    'id' => $review->id,
                    'review_by' => $review->review_by,
                    'review_by_name' => ($review->reviewBy)?$review->reviewBy->name:null,
                    'review_by_photo' => ($review->reviewBy && $review->reviewBy->photo !=null)?ResizeImage($review->reviewBy->photo,500,500):'',
                    'rating' => $review->rating,
                    'review' => $review->review ?? null,
					'review_images'=> $this->getreviewimages($review->review_images),
                    'created_at' => date('Y-m-d H:i:s',strtotime($review->created_at))
                ]);
            }
			$count = user_reviews::where('review_by',Auth::user()->id)->where('user_id',$all['user_id'])->count();
			$already_reviewed = 0;
            if($count > 0){
				$already_reviewed = 1;
			}   

            $res['currentPage'] = $reviews->currentPage();
            $res['hasMorePages'] = $reviews->hasMorePages();
            $res['already_reviewed'] = $already_reviewed;
            $res['reviews'] = $data;

            return $this->SendResponse($res, 'Success', 200);

        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }
	public function getreviewimages($images,$isSingle = false){
		 if(empty($images)){
            return [];
        }
		
		$images = explode(',',$images);

        $res = [];
        foreach($images as $key => $img){
            $img_get = images::find($img);            
            array_push($res,[
                'id' => (int)$img,
                'image' => asset('uploads/files/post_images/'.$img_get->name),
                //'image' => ResizeImage($img,500,500),                
            ]);

            if($isSingle){
                break;
            }
        }
		
		return $res;

	}

    public function postReview(Request $request)
    {
        try{
            $all = $request->all();

            $validator = Validator::make($all, [
                'user_id' => 'required|numeric',
                'rating' => 'required|numeric|min:0|max:5',
                'review' => 'nullable|string',
				'image' => 'nullable|array|max:9',
                'image.*' => 'nullable|image|mimes:png,jpeg,jpg|max:5120',

            ]);
            
            if ($validator->fails()) {
                return $this->SendResponse(null, $validator->messages()->first(), 400);
            }
			  $images = [];
            if(isset($all['image']) && !empty($all['image'])){
                foreach($all['image'] as $key => $value){
                    array_push($images,UploadImage($value,'post_images','posts'));
                }
            }

    
            user_reviews::create([
                'user_id' => $all['user_id'],
                'rating' => $all['rating'],
                'review' => $all['review'] ?? null,
                'review_by' => Auth::user()->id,
                'review_images' => implode(',',$images),
            ]);
    
            return $this->SendResponse(null, 'Review added successfully.', 200);
        }catch(\Exception $e){
            return $this->SendResponse(null, $e->getMessage(), 500);
        }
    }
}
