<?php
require_once __DIR__ . '/debug_helper.php';


if (!function_exists('fetch_decoration_settings')) {
    function fetch_decoration_settings(PDO $conn, array &$debug = null): array
    {
       return [];
    }
}
  if( !route(2) ):
    $route[2]   = "pages";
  endif;

  // Initialize safe defaults to avoid undefined variable warnings
  $success     = 0;
  $error       = 0;
  $successText = '';
  $errorText   = '';
  $referrer    = '';
  $decoration  = [];  // Initialize decoration array
  $decorationDebugInfo = [];

  if( isset($_SESSION["client"], $_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
      $$key = $value;
    }
    unset($_SESSION["client"]);
  endif;

  $menuList = ["Pages"=>"pages","Announcements"=>"news","Blog"=>"blog","Menu"=>"menu","Themes"=>"themes","Languages"=>"language","Folders"=>"files", "Decorations"=>"decorations"];

  if( !array_search(route(2),$menuList) ):
    header("Location:".site_url("admin/appearance"));
  
   elseif( route(2) == "pages" ):
    $access = $user["access"]["pages"];
      if( $access ):
        if( route(3) == "edit" ):
            $title = "Pages";
          if( $_POST ):
            $id = route(4);
            $content = $_POST['content']; // Use direct assignment
            
            // Basic sanitization to prevent XSS. 
            // A library like HTML Purifier is recommended for more robust protection.
            $content = strip_tags($content, '<p><a><img><b><i><u><h1><h2><h3><h4><h5><h6><br><ul><ol><li><blockquote>');

            if( $content == "<br>" || $content == "<p><br></p>" ): $content = ""; endif;
            if( !countRow(["table"=>"pages","where"=>["page_get"=>$id]]) ):
              $error    = 1;
              $icon     = "error";
              $errorText= "Please choose valid payment method";
            else:
              $update = $conn->prepare("UPDATE pages SET page_content=:content WHERE page_get=:id ");
              $update->execute(array("id"=>$id,"content"=>$content ));
                if( $update ):
                  $success    = 1;
                  $successText= "Transaction successful";
                else:
                  $error    = 1;
                  $errorText= "Operation failed";
                endif;
            endif;
          endif;
          $page = $conn->prepare("SELECT * FROM pages WHERE page_get=:get ");
          $page->execute(array("get"=>route(4)));
          $page = $page->fetch(PDO::FETCH_ASSOC); if( !$page ): header("Location:".site_url("admin/appearance/pages")); endif;
        elseif( !route(3) ):
          $pageList = $conn->prepare("SELECT * FROM pages ");
          $pageList->execute(array());
          $pageList = $pageList->fetchAll(PDO::FETCH_ASSOC);
        else:
          header("Location:".site_url("admin/appearance/pages"));
        endif;
      endif;
    if( route(5) ): header("Location:".site_url("admin/appearance/pages")); endif;
    
      elseif( route(2) == "menu" ):
          
    $access = $user["access"]["menu"];
    
          if( $access ):
              
               $id = route(4);
         
        if( $id ):
            
          if(route(3) == "public_true"):

          $update = $conn->prepare("UPDATE menu SET status=:status WHERE id=:id");
          $update = $update->execute(array("id"=>$id,"status"=>2));
          
          header("Location:".site_url("admin/appearance/menu"));

          
          elseif(route(3) == "public_false"):

          $update = $conn->prepare("UPDATE menu SET status=:status WHERE id=:id");
          $update = $update->execute(array("id"=>$id,"status"=>1));
           
          header("Location:".site_url("admin/appearance/menu"));

          
          ## Burası yangın yeri ##
          
          elseif(route(3) == "nopublic_true"): 

              $update = $conn->prepare("UPDATE menu SET public=:public WHERE id=:id");
              $update = $update->execute(array("id"=>$id,"public"=>2));
              
                        header("Location:".site_url("admin/appearance/menu"));

              
          elseif(route(3) == "nopublic_false"): 

              $update = $conn->prepare("UPDATE menu SET public=:public WHERE id=:id");
              $update = $update->execute(array("id"=>$id,"public"=>1));
                    header("Location:".site_url("admin/appearance/menu"));

          endif;

  

        endif;
        
        if (route(3) == "edit" && $_POST) {
            $id = $_POST['id'];
            $name = strip_tags($_POST['name']);
        
            if (!empty($id) && !empty($name)) {
                $update = $conn->prepare("UPDATE menu SET name=:name WHERE id=:id");
                $update->execute(array("id" => $id, "name" => $name));
            }
        
            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }
        
        if (route(3) == "new" && $_POST) {
            $name = strip_tags($_POST['name']);
            $tag = strip_tags($_POST['tag']);
            $visibility = $_POST['visibility'];

            if (!empty($name) && !empty($tag)) {
                $status = ($visibility == 'public') ? 2 : 1;
                $public = ($visibility == 'signed') ? 2 : 1;
                
                $maxOrder = $conn->query("SELECT MAX(menu_order) FROM menu")->fetchColumn();

                $insert = $conn->prepare("INSERT INTO menu (name, tag, status, public, edit, menu_order) VALUES (:name, :tag, :status, :public, 0, :order)");
                $insert->execute([
                    'name' => $name,
                    'tag' => $tag,
                    'status' => $status,
                    'public' => $public,
                    'order' => $maxOrder + 1
                ]);
            }
            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }

        if (route(3) == "delete" && is_numeric(route(4))) {
            $id = route(4);
            $delete = $conn->prepare("DELETE FROM menu WHERE id=:id");
            $delete->execute(['id' => $id]);
            
            header("Location:" . site_url("admin/appearance/menu"));
            exit();
        }
        
        if (route(3) == "save_order" && $_POST) {
            $public_order = $_POST['public_order'] ?? [];

            if (!empty($public_order)) {
                $conn->beginTransaction();
                try {
                    foreach ($public_order as $index => $id) {
                        $update = $conn->prepare("UPDATE menu SET menu_order=:order WHERE id=:id");
                        $update->execute(['order' => $index, 'id' => (int)$id]);
                    }
                    $conn->commit();
                    echo json_encode(['success' => true]);
                } catch (Exception $e) {
                    $conn->rollBack();
                    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'No order data received.']);
            }
            exit();
        }
              
        $public = $conn->prepare("SELECT * FROM menu WHERE menu.edit=:edit ORDER BY menu_order ASC");
        $public->execute(array("edit"=>0));
        $public = $public->fetchAll(PDO::FETCH_ASSOC);
        
        // Dedupe by tag (prefer first item in order)
        $byTag = [];
        foreach ($public as $row) {
            $tag = $row['tag'];
            if (!isset($byTag[$tag])) {
                $byTag[$tag] = $row;
            }
        }
        $public = array_values($byTag);
        
        $nopublic = $conn->prepare("SELECT * FROM menu WHERE menu.edit=:edit ORDER BY menu_order ASC");
        $nopublic->execute(array("edit"=>0));
        $nopublic = $nopublic->fetchAll(PDO::FETCH_ASSOC);
        
        // Dedupe by tag (prefer first item in order)
        $byTag2 = [];
        foreach ($nopublic as $row) {
            $tag = $row['tag'];
            if (!isset($byTag2[$tag])) {
                $byTag2[$tag] = $row;
            }
        }
        $nopublic = array_values($byTag2);
              
        if( $_POST ):
          foreach ($_POST as $key => $value) {
            $$key = $value;
          }
          $conn->beginTransaction();
          $update = $conn->prepare("UPDATE settings SET service_list=:services  WHERE id=:id ");
          $update = $update->execute(array("id"=>1,"services"=>$services  ));
          if( $update ):
            $conn->commit();
            header("Location:".site_url("admin/appearance/menu"));
            $_SESSION["client"]["data"]["success"]    = 1;
            $_SESSION["client"]["data"]["successText"]= "Transaction successful";
          else:
            $conn->rollBack();
            $error    = 1;
            $errorText= "Operation failed";
          endif;
          
        endif;
      endif;

    
    elseif( route(2) == "blog" ):
      
      $titleAdmin = "Blog";
    $access = $user["access"]["blog"];
      if( $access ):
 function permalink($str, $options = array())
 {
     $str = mb_convert_encoding((string)$str, 'UTF-8', mb_list_encodings());
     $defaults = array(
         'delimiter' => '-',
         'limit' => null,
         'lowercase' => true,
         'replacements' => array(),
         'transliterate' => true
     );
     $options = array_merge($defaults, $options);
     $char_map = array(
         // Latin
         'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Æ' => 'AE', 'Ç' => 'C',
         'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
         'Ð' => 'D', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ő' => 'O',
         'Ø' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ű' => 'U', 'Ý' => 'Y', 'Þ' => 'TH',
         'ß' => 'ss',
         'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
         'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
         'ð' => 'd', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o',
         'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ű' => 'u', 'ý' => 'y', 'þ' => 'th',
         'ÿ' => 'y',
         // Latin symbols
         '©' => '(c)',
         // Greek
         'Α' => 'A', 'Β' => 'B', 'Γ' => 'G', 'Δ' => 'D', 'Ε' => 'E', 'Ζ' => 'Z', 'Η' => 'H', 'Θ' => '8',
         'Ι' => 'I', 'Κ' => 'K', 'Λ' => 'L', 'Μ' => 'M', 'Ν' => 'N', 'Ξ' => '3', 'Ο' => 'O', 'Π' => 'P',
         'Ρ' => 'R', 'Σ' => 'S', 'Τ' => 'T', 'Υ' => 'Y', 'Φ' => 'F', 'Χ' => 'X', 'Ψ' => 'PS', 'Ω' => 'W',
         'Ά' => 'A', 'Έ' => 'E', 'Ί' => 'I', 'Ό' => 'O', 'Ύ' => 'Y', 'Ή' => 'H', 'Ώ' => 'W', 'Ϊ' => 'I',
         'Ϋ' => 'Y',
         'α' => 'a', 'β' => 'b', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'h', 'θ' => '8',
         'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => '3', 'ο' => 'o', 'π' => 'p',
         'ρ' => 'r', 'σ' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f', 'χ' => 'x', 'ψ' => 'ps', 'ω' => 'w',
         'ά' => 'a', 'έ' => 'e', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ή' => 'h', 'ώ' => 'w', 'ς' => 's',
         'ϊ' => 'i', 'ΰ' => 'y', 'ϋ' => 'y', 'ΐ' => 'i',
         // Turkish
         'Ş' => 'S', 'İ' => 'I', 'Ç' => 'C', 'Ü' => 'U', 'Ö' => 'O', 'Ğ' => 'G',
         'ş' => 's', 'ı' => 'i', 'ç' => 'c', 'ü' => 'u', 'ö' => 'o', 'ğ' => 'g',
         // Russian
         'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'Yo', 'Ж' => 'Zh',
         'З' => 'Z', 'И' => 'I', 'Й' => 'J', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O',
         'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U', 'Ф' => 'F', 'Х' => 'H', 'Ц' => 'C',
         'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Sh', 'Ъ' => '', 'Ы' => 'Y', 'Ь' => '', 'Э' => 'E', 'Ю' => 'Yu',
         'Я' => 'Ya',
         'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh',
         'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
         'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c',
         'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu',
         'я' => 'ya',
         // Ukrainian
         'Є' => 'Ye', 'І' => 'I', 'Ї' => 'Yi', 'Ґ' => 'G',
         'є' => 'ye', 'і' => 'i', 'ї' => 'yi', 'ґ' => 'g',
         // Czech
         'Č' => 'C', 'Ď' => 'D', 'Ě' => 'E', 'Ň' => 'N', 'Ř' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ů' => 'U',
         'Ž' => 'Z',
         'č' => 'c', 'ď' => 'd', 'ě' => 'e', 'ň' => 'n', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ů' => 'u',
         'ž' => 'z',
         // Polish
         'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'e', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'o', 'Ś' => 'S', 'Ź' => 'Z',
         'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z',
         // Latvian
         'Ā' => 'A', 'Č' => 'C', 'Ē' => 'E', 'Ģ' => 'G', 'Ī' => 'i', 'Ķ' => 'k', 'Ļ' => 'L', 'Ņ' => 'N',
         'Š' => 'S', 'Ū' => 'u', 'Ž' => 'Z',
         'ā' => 'a', 'č' => 'c', 'ē' => 'e', 'ģ' => 'g', 'ī' => 'i', 'ķ' => 'k', 'ļ' => 'l', 'ņ' => 'n',
         'š' => 's', 'ū' => 'u', 'ž' => 'z'
     );
     $str = preg_replace(array_keys($options['replacements']), $options['replacements'], $str);
     if ($options['transliterate']) {
         $str = str_replace(array_keys($char_map), $char_map, $str);
     }
     $str = preg_replace('/[^\p{L}\p{Nd}]+/u', $options['delimiter'], $str);
     $str = preg_replace('/(' . preg_quote($options['delimiter'], '/') . '){2,}/', '$1', $str);
     $str = mb_substr($str, 0, ($options['limit'] ? $options['limit'] : mb_strlen($str, 'UTF-8')), 'UTF-8');
     $str = trim($str, $options['delimiter']);
     return $options['lowercase'] ? mb_strtolower($str, 'UTF-8') : $str;
 }
 
        // Category Management
        if( route(3) == "categories" ):
            if( route(4) == "delete" ):
                $id = route(5);
                if( !countRow(["table"=>"blog_categories","where"=>["id"=>$id]]) ):
                    $error = 1;
                    $errorText = "Please select a valid category.";
                else:
                    $delete = $conn->prepare("DELETE FROM blog_categories WHERE id=:id ");
                    $delete->execute(array("id"=>$id));
                    if( $delete ):
                        $success = 1;
                        $successText = "Category deleted successfully.";
                    else:
                        $error = 1;
                        $errorText = "Operation failed.";
                    endif;
                endif;
            endif;
            
            if($_POST):
                $name = strip_tags($_POST['name']);
                $slug = permalink($name);

                if( empty($name) ):
                    $error = 1;
                    $errorText = "Category name cannot be empty.";
                else:
                    $insert = $conn->prepare("INSERT INTO blog_categories SET name=:name, slug=:slug");
                    $insert->execute(array("name"=>$name, "slug"=>$slug));
                    if( $insert ):
                        $success = 1;
                        $successText = "Category created successfully.";
                    else:
                        $error = 1;
                        $errorText = "Operation failed.";
                    endif;
                endif;
            endif;

            $categories = $conn->prepare("SELECT * FROM blog_categories ORDER BY name ASC");
            $categories->execute();
            $categories = $categories->fetchAll(PDO::FETCH_ASSOC);
        endif;


 
        if( route(3) == "edit" ):
          $id = route(4);
          if( !countRow(["table"=>"blogs","where"=>["id"=>$id]]) ) {
              header("Location:".site_url("admin/appearance/blog"));
              exit();
          }
          $post = $conn->prepare("SELECT * FROM blogs WHERE id=:id");
          $post->execute(array("id"=>$id));
          $post = $post->fetch(PDO::FETCH_ASSOC);

          if( $_POST ):
            $name     = strip_tags($_POST['name']);
            $content  = $_POST['content']; // Allow HTML content
            $status   = in_array($_POST['status'], ['published', 'draft']) ? $_POST['status'] : 'draft';
            $meta_title = strip_tags($_POST['meta_title']);
            $meta_description = strip_tags($_POST['meta_description']);
            $meta_keywords = strip_tags($_POST['meta_keywords']);
            $categories = is_array($_POST['categories']) ? $_POST['categories'] : [];

            // Handle FAQs
            $faqs = [];
            if (isset($_POST['faq_question']) && is_array($_POST['faq_question'])) {
                foreach ($_POST['faq_question'] as $k => $q) {
                    if (!empty($q) && !empty($_POST['faq_answer'][$k])) {
                        $faqs[] = [
                            'question' => $q,
                            'answer' => $_POST['faq_answer'][$k]
                        ];
                    }
                }
            }
            $faqs_json = !empty($faqs) ? json_encode($faqs, JSON_UNESCAPED_UNICODE) : null;

            $logo_newname = $post['blog_image'];

            if ( isset($_FILES["logo"]) && $_FILES["logo"]["error"] == 0 && in_array($_FILES["logo"]["type"], ["image/jpeg", "image/jpg", "image/png", "image/gif"]) ):
              $logo_name    = $_FILES["logo"]["name"];
              $uzanti       = substr($logo_name, -4, 4);
              $logo_newname = "images/blog/".uniqid().$uzanti;
              move_uploaded_file($_FILES["logo"]["tmp_name"], $logo_newname);
            endif;
        
           if( empty($content) ):
             $error    = 1;
             $errorText= "Please write a blog";
             $icon     = "error";
           elseif( empty($name) ):
             $error    = 1;
             $errorText= "Write name";
             $icon     = "error";
           else:
                 // Ensure faqs column exists
                 try {
                     $conn->query("SELECT faqs FROM blogs LIMIT 1");
                 } catch (Exception $e) {
                     $conn->query("ALTER TABLE blogs ADD COLUMN faqs LONGTEXT DEFAULT NULL");
                 }

                 $update = $conn->prepare("UPDATE blogs SET blog_content=:content, blog_title=:name, blog_image=:logo, blog_status=:status, meta_title=:meta_title, meta_description=:meta_description, meta_keywords=:meta_keywords, faqs=:faqs WHERE id=:id ");
                 $update->execute(array("id"=>$id,"content"=>$content,"name"=>$name,"logo"=>$logo_newname, "status"=>$status, "meta_title"=>$meta_title, "meta_description"=>$meta_description, "meta_keywords"=>$meta_keywords, "faqs"=>$faqs_json ));
                   
                   // Update categories
                   $delete = $conn->prepare("DELETE FROM blog_post_categories WHERE post_id=:id");
                   $delete->execute(['id' => $id]);
                   foreach($categories as $category_id){
                       $insert = $conn->prepare("INSERT INTO blog_post_categories SET post_id=:post_id, category_id=:category_id");
                       $insert->execute(['post_id' => $id, 'category_id' => $category_id]);
                   }

                   if( $update ):
                     header("Location: ".site_url("admin/appearance/blog/edit/".$id));
                     $_SESSION["client"]["data"]["success"]    = 1;
                     $_SESSION["client"]["data"]["successText"]= "Transaction successful";
                   else:
                     $error    = 1;
                     $errorText= "Operation failed";
                   endif;
               endif;
             endif;
             $post = $conn->prepare("SELECT * FROM blogs WHERE id=:id ORDER BY blog_created DESC ");
             $post->execute(array("id"=>route(4)));
             $post = $post->fetch(PDO::FETCH_ASSOC); if( !$post ): header("Location:".site_url("admin/appearance/blog")); 
            endif;
            
            // Get all categories for the form
            $all_categories = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $post_categories = $conn->query("SELECT category_id FROM blog_post_categories WHERE post_id=".(int)$id)->fetchAll(PDO::FETCH_COLUMN);


        elseif( !route(3) ):
            
            
              if( $_POST ):
                $name     = strip_tags($_POST['name']);
                $content  = $_POST['content']; // Allow HTML content
                $status   = in_array($_POST['status'], ['published', 'draft']) ? $_POST['status'] : 'draft';
                $meta_title = strip_tags($_POST['meta_title']);
                $meta_description = strip_tags($_POST['meta_description']);
                $meta_keywords = strip_tags($_POST['meta_keywords']);
                $categories = is_array($_POST['categories']) ? $_POST['categories'] : [];

                // Handle FAQs
                $faqs = [];
                if (isset($_POST['faq_question']) && is_array($_POST['faq_question'])) {
                    foreach ($_POST['faq_question'] as $k => $q) {
                        if (!empty($q) && !empty($_POST['faq_answer'][$k])) {
                            $faqs[] = [
                                'question' => $q,
                                'answer' => $_POST['faq_answer'][$k]
                            ];
                        }
                    }
                }
                $faqs_json = !empty($faqs) ? json_encode($faqs, JSON_UNESCAPED_UNICODE) : null;

                $logo_newname = "";

                if ( isset($_FILES["logo"]) && $_FILES["logo"]["error"] == 0 && in_array($_FILES["logo"]["type"], ["image/jpeg", "image/jpg", "image/png", "image/gif"]) ):
                    $logo_name      = $_FILES["logo"]["name"];
                    $uzanti         = substr($logo_name,-4,4);
                    $logo_newname   = "images/blog/".uniqid().".jpg";
                    move_uploaded_file($_FILES["logo"]["tmp_name"],$logo_newname);
                endif;
        
           if( empty($content) ):
             $error    = 1;
             $errorText= "Please write a blog";
             $icon     = "error";
           elseif( empty($name) ):
             $error    = 1;
             $errorText= "Write name";
             $icon     = "error";
           else:
               
                 // Ensure faqs column exists
                 try {
                     $conn->query("SELECT faqs FROM blogs LIMIT 1");
                 } catch (Exception $e) {
                     $conn->query("ALTER TABLE blogs ADD COLUMN faqs LONGTEXT DEFAULT NULL");
                 }

             $insert = $conn->prepare("INSERT INTO blogs SET blog_content=:content, blog_title=:name, blog_image=:logo, blog_created=:date, url=:url, blog_status=:status, meta_title=:meta_title, meta_description=:meta_description, meta_keywords=:meta_keywords, faqs=:faqs ");
             $insert = $insert->execute(array("content"=>$content,"name"=>$name,"logo"=>$logo_newname,"date"=>date("Y-m-d H:i:s"),"url"=>permalink($name), "status"=>$status, "meta_title"=>$meta_title, "meta_description"=>$meta_description, "meta_keywords"=>$meta_keywords, "faqs"=>$faqs_json ));
                 
                   if( $insert ):
                     $post_id = $conn->lastInsertId();
                     // Assign categories
                     foreach($categories as $category_id){
                         $insertCat = $conn->prepare("INSERT INTO blog_post_categories SET post_id=:post_id, category_id=:category_id");
                         $insertCat->execute(['post_id' => $post_id, 'category_id' => $category_id]);
                     }
                     $success    = 1;
                     $successText= "Transaction successful";
                     $referrer = site_url("admin/appearance/blog");
                   else:
                     $error    = 1;
                     $errorText= "Operation failed";
                   endif;
               endif;
             endif;
     
       
            
          // Pagination
            $page = 1;
            if(isset($_GET["page"]) && is_numeric($_GET["page"])){
                $page = intval($_GET["page"]);
            }
            $perPage  = 10;
            $total    = $conn->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
            $posts    = $conn->prepare("SELECT * FROM blogs ORDER BY blog_created DESC LIMIT :offset, :limit");
            $posts->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
            $posts->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $posts->execute();
            $postList = $posts->fetchAll(PDO::FETCH_ASSOC);
            
            // Get all categories for the form
            $all_categories = $conn->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
          
          elseif( route(3) == "delete-image" ):
            $id = route(4);
            $post = $conn->prepare("SELECT * FROM blogs WHERE id=:id");
            $post->execute(array("id"=>$id));
            $post = $post->fetch(PDO::FETCH_ASSOC);
            
            if( $post ):
                if( file_exists($post["blog_image"]) ):
                    unlink($post["blog_image"]);
                endif;
                $update = $conn->prepare("UPDATE blogs SET blog_image=:image WHERE id=:id ");
                $update->execute(array("image"=>"", "id"=>$id));
            endif;
            
            header("Location:".site_url("admin/appearance/blog/edit/".$id));
            exit();

          elseif( route(3) == "delete" ):
          $id = route(4);
            if( !countRow(["table"=>"blogs","where"=>["id"=>$id]]) ):
              $error    = 1;
              $icon     = "error";
              $errorText= "Please select valid payout bonus";
            else:
              $delete = $conn->prepare("DELETE FROM blogs WHERE id=:id ");
              $delete->execute(array("id"=>$id));
      
                if( $delete ):
                  $error    = 1;
                  $icon     = "success";
                  $errorText= "Transaction successful";
                  $referrer = site_url("admin/appearance/blog");
                else:
                  $error    = 1;
                  $icon     = "error";
                  $errorText= "Operation failed";
                endif;
            endif;
             header("Location:".site_url("admin/appearance/blog"));
            exit();
        else:
          if (route(3) != "categories") {
            header("Location:".site_url("admin/appearance/blog"));
          }
        endif;
      endif;
    if( route(5) ): header("Location:".site_url("admin/appearance/blog")); endif;
    
    
  elseif( route(2) == "themes" ):
      $titleAdmin = "Themes";
    $access = $user["access"]["themes"];
      if( $access ):
        if( route(3) == "active" && countRow(["table"=>"themes","where"=>["theme_dirname"=>route(4)]]) ):
          $update = $conn->prepare("UPDATE settings SET site_theme=:theme WHERE id=:id ");
          $update->execute(array("id"=>1,"theme"=>route(4)));
          
          unset($_SESSION["theme"]);
          
          header("Location:".site_url("admin/appearance/themes"));
        elseif( route(3) && countRow(["table"=>"themes","where"=>["theme_dirname"=>route(3)]]) ):
          $lyt   =  isset($_GET["file"]) ? basename($_GET["file"]) : null;
          $theme = $conn->prepare("SELECT * FROM themes WHERE theme_dirname=:name");
          $theme->execute(array("name"=>route(3)));
          $theme = $theme->fetch(PDO::FETCH_ASSOC);
          
          // Resolve editable file path for the selected layout
          $dir = null;    // directory text used in view
          $fn  = null;    // full file path used for reading/writing
          
          // Base theme directory and dynamic CSS discovery
          $baseThemeDir = 'core/temp/client/'.$theme['theme_dirname'];
          $allowedCssFiles = [];
          $cssDir = $baseThemeDir.'/css';
          if (is_dir($cssDir)) {
            $cssGlob = glob($cssDir.'/*.css');
            if ($cssGlob) {
              foreach ($cssGlob as $cssPath) {
                $allowedCssFiles[] = basename($cssPath);
              }
            }
          }
          if (empty($allowedCssFiles)) {
            $allowedCssFiles = ["bootstrap.css","style.css"];
          }

          // Allowed layouts (must stay in sync with view)
          $allowedLayouts = [
            "HTML"=>[
              "header.twig","footer.twig","account.twig","addfunds.twig","api.twig",
              "login.twig","signup.twig","neworder.twig","orders.twig","dripfeeds.twig","subscriptions.twig",
              "services.twig","child-panels.twig","tickets.twig","viewticket.twig","blog.twig","blogpost.twig","verify.twig","affiliates.twig",
              "resetpassword.twig",
              "terms.twig","faq.twig","404.twig"
            ],
            "CSS"=>$allowedCssFiles,
            // JS files live at project root in this build
            "JS"=>["bootstrap.js","script.js"]
          ];

          if ($lyt) {
            $group = null;
            foreach ($allowedLayouts as $g => $files) {
              if (in_array($lyt, $files, true)) { $group = $g; break; }
            }

            if ($group === 'HTML') {
              $dir = $baseThemeDir;
              $fn  = $dir.'/'.$lyt;
            } elseif ($group === 'CSS') {
              $dir = $baseThemeDir.'/css';
              $fn  = $dir.'/'.$lyt;
            } elseif ($group === 'JS') {
              $dir = '';
              $fn  = $lyt; // project-root file
            } else {
              // Invalid file requested; reset to info state
              $lyt = null;
            }

            // If resolved file is missing, fall back to info state
            if ($lyt && (!$fn || !is_file($fn))) {
              $lyt = null;
              $dir = null;
              $fn  = null;
            }
          }
           
          if( $_POST ):
            $text = $_POST["code"];
            $text = str_replace("&lt;","<",$text);
            $text = str_replace("&gt;",">",$text);
            $text = str_replace("&quot;",'"',$text);
            if ($fn) {
              $updated_file   = fopen($fn,"w");
              fwrite($updated_file, $text);
              fclose($updated_file);
            }
            header("Location:".site_url("admin/appearance/themes/".$theme["theme_dirname"]."?file=".$lyt));
          endif;
        elseif( route(3) && !countRow(["table"=>"themes","where"=>["theme_dirname"=>route(3)]]) ):
          header("Location:".site_url("admin/appearance/themes"));
        else:
          $themes = $conn->prepare("SELECT * FROM themes ORDER BY id DESC");
          $themes->execute(array());
          $themes = $themes->fetchAll(PDO::FETCH_ASSOC);
        endif;
      endif;


  elseif( route(2) == "language" ):
    $access = $user["access"]["pages"];
    if( $access ):
        if( route(3) == "new" && $_POST ):
            $language = strip_tags($_POST["language"]);
            $code     = strip_tags($_POST["languagecode"]);
            if( empty($language) ):
                $error    = 1;
                $errorText= "Language name cannot be empty";
            elseif( empty($code) ):
                $error    = 1;
                $errorText= "Language code cannot be empty";
            elseif( countRow(["table"=>"languages","where"=>["language_code"=>$code]]) ):
                $error    = 1;
                $errorText= "Language code already exists";
            else:
                $insert = $conn->prepare("INSERT INTO languages SET language_name=:name, language_code=:code, language_type=:type, default_language=:default");
                $insert->execute(array("name"=>$language,"code"=>$code,"type"=>2,"default"=>0));
                if( $insert ):
                    $content = '<?php ' . PHP_EOL . PHP_EOL . '$languageArray= ' . var_export($_POST["Language"], true) . ';';
                    file_put_contents("core/language/".$code.".php", $content);
                    
                    $success    = 1;
                    $successText= "Transaction successful";
                    $referrer = site_url("admin/appearance/language");
                else:
                    $error    = 1;
                    $errorText= "Operation failed";
                endif;
            endif;
        elseif( route(3) && !in_array(route(3), ["new", "delete"]) && !isset($_GET["lang-id"]) ):
            $langCode = route(3);
            if( $_POST ):
                $languageName = strip_tags($_POST["language"]);
                $update = $conn->prepare("UPDATE languages SET language_name=:name WHERE language_code=:code");
                $update->execute(array("name"=>$languageName,"code"=>$langCode));
                
                $content = '<?php ' . PHP_EOL . PHP_EOL . '$languageArray= ' . var_export($_POST["Language"], true) . ';';
                file_put_contents("core/language/".$langCode.".php", $content);
                
                $success    = 1;
                $successText= "Transaction successful";
            endif;
            
            $language = $conn->prepare("SELECT * FROM languages WHERE language_code=:code");
            $language->execute(array("code"=>$langCode));
            $language = $language->fetch(PDO::FETCH_ASSOC);
            
            if( file_exists("core/language/".$langCode.".php") ):
                include "core/language/".$langCode.".php";
            else:
                include "core/language/en.php";
            endif;
            
        elseif( isset($_GET["lang-id"]) ):
             $langCode = $_GET["lang-id"];
             if( isset($_GET["lang-type"]) ):
                 $update = $conn->prepare("UPDATE languages SET language_type=:type WHERE language_code=:code");
                 $update->execute(array("type"=>$_GET["lang-type"],"code"=>$langCode));
             elseif( isset($_GET["lang-default"]) ):
                 $update = $conn->prepare("UPDATE languages SET default_language=0");
                 $update->execute();
                 $update = $conn->prepare("UPDATE languages SET default_language=1 WHERE language_code=:code");
                 $update->execute(array("code"=>$langCode));
             endif;
             header("Location:".site_url("admin/appearance/language"));
             exit();
        elseif( route(3) == "new" ):
             include "core/language/en.php";
        endif;
        
        $languageList = $conn->prepare("SELECT * FROM languages ORDER BY id DESC");
        $languageList->execute();
        $languageList = $languageList->fetchAll(PDO::FETCH_ASSOC);
        
    endif;
    if( route(5) ): header("Location:".site_url("admin/appearance/language")); endif;


 elseif( route(2) == "news" ):

    $access = $user["access"]["pages"];
      if( $access ):
          
        if( route(3) == "new" && $_POST ):
          $icon     = strip_tags($_POST['icon']);
          $title    = strip_tags($_POST['title']);
          $content  = strip_tags($_POST['content'], '<p><a><img><b><i><u><h1><h2><h3><h4><h5><h6><br><ul><ol><li><blockquote>');
          $action_text = strip_tags($_POST['action_text']);
          $action_link = strip_tags($_POST['action_link']);
          $action_style= strip_tags($_POST['action_style']);

          if ( isset($_FILES["image"]) && $_FILES["image"]["error"] == 0 && in_array($_FILES["image"]["type"], ["image/jpeg", "image/jpg", "image/png", "image/gif"]) ) {
            $image_name = $_FILES["image"]["name"];
            $ext = substr($image_name, -4);
            if(!is_dir("images/news")) mkdir("images/news", 0777, true);
            $new_image_name = "images/news/" . uniqid() . $ext;
            if(move_uploaded_file($_FILES["image"]["tmp_name"], $new_image_name)) {
                $icon = $new_image_name;
            }
          }

          if( empty($icon) ):
            $error    = 1;
            $errorText= "Select icon.";
            $icon     = "error";
          elseif( empty($title) ):
            $error    = 1;
            $errorText= "Announcement name cannot be empty";
            $icon     = "error";
          elseif( empty($content) ):
            $error    = 1;
            $errorText= "Announcement content cannot be empty";
            $icon     = "error";
          else:
              
            $conn->beginTransaction();
            $insert = $conn->prepare("INSERT INTO news SET news_icon=:icon, news_title=:title, news_content=:content, news_date=:date, action_text=:action_text, action_link=:action_link, action_style=:action_style ");
            $insert = $insert->execute(array("icon"=>$icon,"title"=>$title,"content"=>$content,"date"=>date("Y-m-d H:i:s"), "action_text"=>$action_text, "action_link"=>$action_link, "action_style"=>$action_style ));
            if( $insert ):
              $conn->commit();
              $referrer = site_url("admin/appearance/news");
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
          endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer,"time"=>1]);
          exit();
        elseif( route(3) == "edit" && $_POST  ):
          $id       = route(4);
          $icon     = strip_tags($_POST['icon']);
          $title    = strip_tags($_POST['title']);
          $content  = strip_tags($_POST['content'], '<p><a><img><b><i><u><h1><h2><h3><h4><h5><h6><br><ul><ol><li><blockquote>');
          $action_text = strip_tags($_POST['action_text']);
          $action_link = strip_tags($_POST['action_link']);
          $action_style= strip_tags($_POST['action_style']);

          if ( isset($_FILES["image"]) && $_FILES["image"]["error"] == 0 && in_array($_FILES["image"]["type"], ["image/jpeg", "image/jpg", "image/png", "image/gif"]) ) {
            $image_name = $_FILES["image"]["name"];
            $ext = substr($image_name, -4);
            if(!is_dir("images/news")) mkdir("images/news", 0777, true);
            $new_image_name = "images/news/" . uniqid() . $ext;
            if(move_uploaded_file($_FILES["image"]["tmp_name"], $new_image_name)) {
                $icon = $new_image_name;
            }
          }
         
          if( empty($icon) ):
            $error    = 1;
            $errorText= "Select icon.";
            $icon     = "error";
          elseif( empty($title) ):
            $error    = 1;
            $errorText= "Announcement name cannot be empty";
            $icon     = "error";
          elseif( empty($content) ):
            $error    = 1;
            $errorText= "Announcement content cannot be empty";
            $icon     = "error";
          else:
   
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE news SET news_icon=:icon, news_title=:title, news_content=:content, action_text=:action_text, action_link=:action_link, action_style=:action_style WHERE id=:id ");
            $update = $update->execute(array("icon"=>$icon,"title"=>$title,"content"=>$content,"id"=>$id, "action_text"=>$action_text, "action_link"=>$action_link, "action_style"=>$action_style));
            if( $update ):
              $conn->commit();
              $referrer = site_url("admin/appearance/news");
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
          endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer,"time"=>1]);
          exit();
              elseif( route(3) == "delete" ):
          $id = route(4);
            if( !countRow(["table"=>"news","where"=>["id"=>$id]]) ):
              $error    = 1;
              $icon     = "error";
              $errorText= "Please select valid announcement";
            else:
              $delete = $conn->prepare("DELETE FROM news WHERE id=:id ");
              $delete->execute(array("id"=>$id));
                if( $delete ):
                  $error    = 1;
                  $icon     = "success";
                  $errorText= "Transaction successful";
                  $referrer = site_url("admin/appearance/news");
                else:
                  $error    = 1;
                  $icon     = "error";
                  $errorText= "Operation failed";
                endif;
            endif;
            echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer,"time"=>0]);
            exit();
        elseif( !route(3) ):
          $newsList = $conn->prepare("SELECT * FROM news ");
          $newsList->execute(array());
          $newsList = $newsList->fetchAll(PDO::FETCH_ASSOC);
        else:
          header("Location:".site_url("admin/appearance/news"));
        endif;
      endif;
      if( route(5) ): header("Location:".site_url("admin/appearance/news")); endif;

      elseif( route(2) == "files" ):
     
      $access = $user["access"]["blog"];
        if( $access ):            
        
              // Ensure 'name' column exists
              try {
                  $conn->query("SELECT name FROM files LIMIT 1");
              } catch (Exception $e) {
                  $conn->query("ALTER TABLE files ADD COLUMN name varchar(255) DEFAULT NULL");
              }

               if( isset($_FILES["logo"]) && is_array($_FILES["logo"]) ):
               
               if ( isset($_FILES["logo"]["type"]) && ( $_FILES["logo"]["type"] == "image/jpeg" || $_FILES["logo"]["type"] == "image/jpg" || $_FILES["logo"]["type"] == "image/png" || $_FILES["logo"]["type"] == "image/gif"  ) ):
            $logo_name      = $_FILES["logo"]["name"];
            $uzanti         = substr($logo_name,-4,4);
            $logo_newname   = "img/files/".md5(rand(1,999999)).$uzanti;
            $upload_logo    = move_uploaded_file($_FILES["logo"]["tmp_name"],$logo_newname);
            $image_name_input = isset($_POST['image_name']) ? $_POST['image_name'] : null;
               
                $url = site_url($logo_newname);
             
                $insert = $conn->prepare("INSERT INTO files SET link=:link, date=:date, name=:name");      
                $insert = $insert->execute(array("link"=>$url,"date"=>date("Y-m-d H:i:s"), "name"=>$image_name_input));
                
                header("Location:".site_url("admin/appearance/files"));
                exit();
                 
          endif;
          
                endif;
        
                $fileList = $conn->prepare("SELECT * FROM files ORDER BY date DESC ");
                $fileList->execute(array());
                $fileList = $fileList->fetchAll(PDO::FETCH_ASSOC);
                
                //1
                if( route(3) == "delete" ):
                    $id = route(4);
                    
                    if( countRow(["table"=>"files","where"=>["id"=>$id]]) ):
                        $delete = $conn->prepare("DELETE FROM files WHERE id=:id ");
                        $delete->execute(array("id"=>$id));
                    endif;
                    
                    header("Location:".site_url("admin/appearance/files"));
                    exit();
                endif;
                //1

  endif;

      if( route(5) ): header("Location:".site_url("admin/appearance/files")); 
 endif;
 
  elseif( route(2) == "decorations" ):
      $access = $user["access"]["themes"]; 
      if( $access ):
        if( $_POST ):
            // Main activation - Handle as direct value (from select) or fallback to 0
            $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 0;
            
            // Feature toggles - Handle as direct value (from select) or fallback to 'false'
            $snow_fall = isset($_POST['snow_fall']) ? $_POST['snow_fall'] : 'false';
            $garlands  = isset($_POST['garlands']) ? $_POST['garlands'] : 'false';
            $fire_works= isset($_POST['fire_works']) ? $_POST['fire_works'] : 'false';
            $toys      = isset($_POST['toys']) ? $_POST['toys'] : 'false';
            
            $snowflakes = $_POST['snowflakes'] ?? 50;
            $snow_speed = $_POST['snow_speed'] ?? 5;
            $gar_shape  = $_POST['gar_shape'] ?? '';
            $gar_style  = $_POST['gar_style'] ?? '';
            $fire_size  = $_POST['fire_size'] ?? '1.0';
            $fire_speed = $_POST['fire_speed'] ?? '';
            $toy_size   = $_POST['toy_size'] ?? 50;
            $toy_quantity = $_POST['toy_quantity'] ?? 20;
            $toy_speed  = $_POST['toy_speed'] ?? 3;
            $toy_launch = $_POST['toy_launch'] ?? 'infinite';
            
            // Individual toys - Keep as checkboxes (isset check is correct for checkboxes)
            $toy_a = isset($_POST['toy_a']) ? 1 : 0;
            $toy_b = isset($_POST['toy_b']) ? 1 : 0;
            $toy_c = isset($_POST['toy_c']) ? 1 : 0;
            $toy_d = isset($_POST['toy_d']) ? 1 : 0;
            $toy_e = isset($_POST['toy_e']) ? 1 : 0;
            $toy_f = isset($_POST['toy_f']) ? 1 : 0;
            $toy_g = isset($_POST['toy_g']) ? 1 : 0;
            $toy_h = isset($_POST['toy_h']) ? 1 : 0;
            $toy_i = isset($_POST['toy_i']) ? 1 : 0;
            $toy_j = isset($_POST['toy_j']) ? 1 : 0;
            $toy_k = isset($_POST['toy_k']) ? 1 : 0;
            $toy_l = isset($_POST['toy_l']) ? 1 : 0;
            
            // New Features
            $confetti = isset($_POST['confetti']) ? $_POST['confetti'] : 'false';
            $music_volume = isset($_POST['music_volume']) ? (int)$_POST['music_volume'] : 50;
            $balloons = isset($_POST['balloons']) ? $_POST['balloons'] : 'false';
            $cursor_trail = isset($_POST['cursor_trail']) ? $_POST['cursor_trail'] : 'false';
            
            // Handle Music Upload
            $music_file = $decoration['music_file'] ?? '';
            if (isset($_FILES['music_upload']) && $_FILES['music_upload']['error'] == 0) {
                $allowed = ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'application/octet-stream'];
                if (in_array($_FILES['music_upload']['type'], $allowed)) {
                    $ext = pathinfo($_FILES['music_upload']['name'], PATHINFO_EXTENSION);
                    $target_dir = "assets/uploads/music/";
                    if (!file_exists($target_dir)) {
                        mkdir($target_dir, 0777, true);
                    }
                    $new_filename = uniqid() . '.' . $ext;
                    $target_file = $target_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['music_upload']['tmp_name'], $target_file)) {
                        $music_file = $target_file;
                    }
                }
            }

            $check = $conn->query("SELECT id FROM decoration WHERE id=1");
            if( $check->rowCount() == 0 ){
                $conn->query("INSERT INTO decoration (id) VALUES (1)");
            }

            // Ensure columns exist before update (for existing installations)
            try {
                $conn->query("SELECT confetti FROM decoration LIMIT 1");
            } catch (Exception $e) {
                $conn->query("ALTER TABLE decoration ADD COLUMN confetti varchar(10) DEFAULT 'false'");
                $conn->query("ALTER TABLE decoration ADD COLUMN music_file varchar(255) DEFAULT NULL");
                $conn->query("ALTER TABLE decoration ADD COLUMN music_volume int(11) DEFAULT 50");
            }
            try {
                $conn->query("SELECT balloons FROM decoration LIMIT 1");
            } catch (Exception $e) {
                $conn->query("ALTER TABLE decoration ADD COLUMN balloons varchar(10) DEFAULT 'false'");
                $conn->query("ALTER TABLE decoration ADD COLUMN cursor_trail varchar(10) DEFAULT 'false'");
            }

            $update = $conn->prepare("UPDATE decoration SET 
                is_active=:is_active,
                snow_fall=:snow_fall,
                garlands=:garlands,
                fire_works=:fire_works,
                toys=:toys,
                confetti=:confetti,
                balloons=:balloons,
                cursor_trail=:cursor_trail,
                music_file=:music_file,
                music_volume=:music_volume,
                snowflakes=:snowflakes,
                snow_speed=:snow_speed,
                gar_shape=:gar_shape,
                gar_style=:gar_style,
                fire_size=:fire_size,
                fire_speed=:fire_speed,
                toy_size=:toy_size,
                toy_quantity=:toy_quantity,
                toy_speed=:toy_speed,
                toy_launch=:toy_launch,
                toy_a=:toy_a, toy_b=:toy_b, toy_c=:toy_c, toy_d=:toy_d, 
                toy_e=:toy_e, toy_f=:toy_f, toy_g=:toy_g, toy_h=:toy_h, 
                toy_i=:toy_i, toy_j=:toy_j, toy_k=:toy_k, toy_l=:toy_l
                WHERE id=1");
            
            $result = $update->execute([
                'is_active' => $is_active,
                'snow_fall' => $snow_fall,
                'garlands' => $garlands,
                'fire_works' => $fire_works,
                'toys' => $toys,
                'confetti' => $confetti,
                'balloons' => $balloons,
                'cursor_trail' => $cursor_trail,
                'music_file' => $music_file,
                'music_volume' => $music_volume,
                'snowflakes' => $snowflakes,
                'snow_speed' => $snow_speed,
                'gar_shape' => $gar_shape,
                'gar_style' => $gar_style,
                'fire_size' => $fire_size,
                'fire_speed' => $fire_speed,
                'toy_size' => $toy_size,
                'toy_quantity' => $toy_quantity,
                'toy_speed' => $toy_speed,
                'toy_launch' => $toy_launch,
                'toy_a' => $toy_a, 'toy_b' => $toy_b, 'toy_c' => $toy_c, 'toy_d' => $toy_d,
                'toy_e' => $toy_e, 'toy_f' => $toy_f, 'toy_g' => $toy_g, 'toy_h' => $toy_h,
                'toy_i' => $toy_i, 'toy_j' => $toy_j, 'toy_k' => $toy_k, 'toy_l' => $toy_l
            ]);

            if( $result ):
                $success    = 1;
                $successText= "Settings updated successfully";
                $referrer = site_url("admin/appearance/decorations");
            else:
                $error    = 1;
                $errorText= "Operation failed";
            endif;
        endif;

        $decoration = $conn->query("SELECT * FROM decoration WHERE id=1")->fetch(PDO::FETCH_ASSOC);
        if(!$decoration) {
             $conn->query("INSERT INTO decoration (id) VALUES (1)");
             $decoration = $conn->query("SELECT * FROM decoration WHERE id=1")->fetch(PDO::FETCH_ASSOC);
        }
      endif;
 
 
 
   
  endif;

  require admin_view('appearance');
