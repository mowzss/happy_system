<?php
declare (strict_types=1);


namespace app\common\util;

class CrudUtil
{
    
    public static function getButtonHtml(mixed $buttons = [], string $type = 'right'): string
    {
        // 如果 buttons 为 false，直接返回空字符串
        if ($buttons === false) {
            return '';
        }
        // 如果 buttons 为空数组，默认添加编辑和删除按钮
        if (empty($buttons)) {
            
            if ($type === 'right') {
                $buttons = [
                    ['event' => 'edit', 'name' => '编辑'],
                    ['event' => 'del', 'name' => '删除'],
                ];
            } elseif ($type === 'top') {
                $buttons = [
                    ['event' => 'add', 'name' => '添加'],
                    ['event' => 'del', 'name' => '删除'],
                ];
            }
            
        }
        $html = '';
        foreach ($buttons as $button) {
            // 检查是否应该跳过该按钮
            if (isset($button['edit']) && $button['edit'] === false) {
                continue;
            }
            if (isset($button['del']) && $button['del'] === false) {
                continue;
            }

            $event = $button['event'] ?? '';
            // 设置默认名称
            $name = isset($button['name']) && !empty($button['name']) ? $button['name'] : ($event === 'edit' ? '编辑' : ($event === 'del' ? '删除' : ($event === 'add' ? '添加' : '')));
            
            // 构建URL并替换占位符为 {{d.xx}}
            $url = isset($button['url']) ? preg_replace_callback('/__([\w]+)__/i', function ($ar) {
                return "{{d." . $ar[1] . "}}";
            }, $button['url']) : '';
            
            // 设置默认类名，根据 type 判断是否添加 layui-btn-xs
            $className = 'layui-btn ' . ($type !== 'top' ? 'layui-btn-xs ' : 'layui-btn-sm ') . (!empty($button['class']) ? $button['class'] : '');
            if ($event === 'del') {
                $className .= ' layui-btn-danger'; // 为删除按钮添加危险样式
            }

            // 声明式动作按钮由 layModal 的 body 委托接管。若同时输出 lay-event，
            // layui table 的事件处理会阻止冒泡，导致 data-confirm-ajax 等属性完全不生效。
            $extra = (isset($button['extra']) && is_array($button['extra'])) ? $button['extra'] : [];
            $modalActions = ['data-confirm-ajax', 'data-ajax', 'data-modal', 'data-open'];
            $hasModalAction = false;
            foreach ($modalActions as $action) {
                if (!empty($extra[$action])) {
                    $hasModalAction = true;
                    break;
                }
            }
            $eventAttr = !empty($event) && !$hasModalAction ? "lay-event=\"{$event}\"" : '';
            
            // 根据 type 添加特定属性
            $typeAttr = '';
            if (!empty($button['type'])) {
                $typeAttr = "{$button['type']}=\"{$url}\"";
            }
            
            // 处理额外的HTML属性
            $extraAttrs = '';
            if (isset($button['extra']) && is_array($button['extra'])) {
                foreach ($button['extra'] as $key => $value) {
                    $extraAttrs .= " {$key}=\"{$value}\"";
                }
            }
            
            // 生成按钮HTML
            if ($name !== '') {
                $html .= "<button class=\"{$className}\" {$eventAttr} {$typeAttr}{$extraAttrs}>{$name}</button>";
            }
        }
        return $html;
    }
    
    /**
     * 获取必填字段
     * @param array $fields
     * @return array
     */
    public static function getRequiredFieldNames(array $fields): array
    {
        // 过滤出 required 为 true 的字段
        $requiredFields = array_filter($fields, function ($field) {
            return isset($field['required']) && $field['required'] === true;
        });
        
        // 创建 name => label 的关联数组
        $requiredFieldPairs = [];
        foreach ($requiredFields as $field) {
            if (isset($field['name']) && isset($field['label'])) {
                $requiredFieldPairs[$field['name']] = $field['label'];
            }
        }
        
        return $requiredFieldPairs;
    }
}
