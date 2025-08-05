<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Poster extends CI_Controller {
    
    public function __construct() {
        parent::__construct();
        $this->load->model('Poster_model');
        $this->load->model('Category_model');
        $this->load->library('jwt_library');
        header('Content-Type: application/json');
        
        // Enable CORS
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, Authorization, X-API-KEY');
        
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') { 
            exit(0);
        }
        
        $this->validate_api_key();
    }
    
    /**
     * Validate API Key
     */
    private function validate_api_key() {
        $api_key = $this->input->get_request_header('X-API-KEY', TRUE);
        $valid_api_key = $this->config->item('api_key');
        
        if (!$api_key || $api_key !== $valid_api_key) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid API key']);
            exit;
        }
    }
    
    /**
     * Validate JWT Token
     */
    private function validate_jwt() {
        $auth_header = $this->input->get_request_header('Authorization', TRUE);
        
        if (!$auth_header) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Authorization header missing']);
            exit;
        }
        
        $token = str_replace('Bearer ', '', $auth_header);
        $user_data = $this->jwt_library->get_user_from_token($token);
        
        if (!$user_data) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid or expired token']);
            exit;
        }
        
        return $user_data;
    }
    
    /**
     * Get all posters
     */
    public function index() {
        if ($this->input->method() !== 'get') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $page = (int)$this->input->get('page') ?: 1;
        $limit = (int)$this->input->get('limit') ?: 20;
        $category_id = $this->input->get('category_id');
        $search = $this->input->get('search');
        
        $posters = $this->Poster_model->get_all($page, $limit, $category_id, $search);
        $total = $this->Poster_model->count_all($category_id, $search);
        
        echo json_encode([
            'success' => true,
            'data' => $posters,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => ceil($total / $limit),
                'total_items' => $total,
                'per_page' => $limit
            ]
        ]);
    }
    
    /**
     * Get single poster
     */
    public function show($id) {
        if ($this->input->method() !== 'get') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $poster = $this->Poster_model->get_by_id($id);
        
        if (!$poster) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Poster not found']);
            return;
        }
        
        // Increment view count
        $this->Poster_model->increment_views($id);
        
        echo json_encode([
            'success' => true,
            'data' => $poster
        ]);
    }
    
    /**
     * Create new poster
     */
    public function create() {
        if ($this->input->method() !== 'post') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $user_data = $this->validate_jwt();
        $input = json_decode(trim(file_get_contents('php://input')), true);
        
        $required_fields = ['title', 'image_url', 'category_id'];
        foreach ($required_fields as $field) {
            if (!isset($input[$field]) || empty($input[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        // Validate category exists
        if (!$this->Category_model->get_by_id($input['category_id'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid category']);
            return;
        }
        
        $poster_data = [
            'title' => $input['title'],
            'description' => $input['description'] ?? '',
            'image_url' => $input['image_url'],
            'thumbnail_url' => $input['thumbnail_url'] ?? $input['image_url'],
            'category_id' => $input['category_id'],
            'tags' => $input['tags'] ?? '',
            'is_premium' => isset($input['is_premium']) ? (int)$input['is_premium'] : 0,
            'is_featured' => isset($input['is_featured']) ? (int)$input['is_featured'] : 0,
            'download_count' => 0,
            'view_count' => 0,
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        $poster_id = $this->Poster_model->create($poster_data);
        
        if ($poster_id) {
            $poster = $this->Poster_model->get_by_id($poster_id);
            echo json_encode([
                'success' => true,
                'message' => 'Poster created successfully',
                'data' => $poster
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Poster creation failed']);
        }
    }
    
    /**
     * Update poster
     */
    public function update($id) {
        if ($this->input->method() !== 'put') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $user_data = $this->validate_jwt();
        $input = json_decode(trim(file_get_contents('php://input')), true);
        
        $poster = $this->Poster_model->get_by_id($id);
        if (!$poster) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Poster not found']);
            return;
        }
        
        $allowed_fields = ['title', 'description', 'image_url', 'thumbnail_url', 'category_id', 'tags', 'is_premium', 'is_featured'];
        $update_data = [];
        
        foreach ($allowed_fields as $field) {
            if (isset($input[$field])) {
                $update_data[$field] = $input[$field];
            }
        }
        
        if (empty($update_data)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'No valid fields to update']);
            return;
        }
        
        // Validate category if provided
        if (isset($update_data['category_id']) && !$this->Category_model->get_by_id($update_data['category_id'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid category']);
            return;
        }
        
        $update_data['updated_at'] = date('Y-m-d H:i:s');
        
        if ($this->Poster_model->update($id, $update_data)) {
            $updated_poster = $this->Poster_model->get_by_id($id);
            echo json_encode([
                'success' => true,
                'message' => 'Poster updated successfully',
                'data' => $updated_poster
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Poster update failed']);
        }
    }
    
    /**
     * Delete poster
     */
    public function delete($id) {
        if ($this->input->method() !== 'delete') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $user_data = $this->validate_jwt();
        
        $poster = $this->Poster_model->get_by_id($id);
        if (!$poster) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Poster not found']);
            return;
        }
        
        if ($this->Poster_model->delete($id)) {
            echo json_encode([
                'success' => true,
                'message' => 'Poster deleted successfully'
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Poster deletion failed']);
        }
    }
    
    /**
     * Get trending posters
     */
    public function trending() {
        if ($this->input->method() !== 'get') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $limit = (int)$this->input->get('limit') ?: 10;
        $days = (int)$this->input->get('days') ?: 7;
        
        $trending_posters = $this->Poster_model->get_trending($limit, $days);
        
        echo json_encode([
            'success' => true,
            'data' => $trending_posters
        ]);
    }
    
    /**
     * Get posters by category
     */
    public function by_category($category_id) {
        if ($this->input->method() !== 'get') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }
        
        $page = (int)$this->input->get('page') ?: 1;
        $limit = (int)$this->input->get('limit') ?: 20;
        
        // Validate category exists
        if (!$this->Category_model->get_by_id($category_id)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Category not found']);
            return;
        }
        
        $posters = $this->Poster_model->get_by_category($category_id, $page, $limit);
        $total = $this->Poster_model->count_by_category($category_id);
        
        echo json_encode([
            'success' => true,
            'data' => $posters,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => ceil($total / $limit),
                'total_items' => $total,
                'per_page' => $limit
            ]
        ]);
    }
}