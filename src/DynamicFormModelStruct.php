<?php
/**
 * @author: Jens Giessmann <jg@handcode.de>
 * @copyright: 2025, Jens Giessmann
 */

namespace handcode\dynamicFormModel;

use yii\base\DynamicModel;
use yii\helpers\Inflector;
use yii\helpers\Json;

/**
 * this is the validation model for struct defined for DynamicFromModel
 */
class DynamicFormModelStruct extends DynamicModel
{

    /**
     * set to false if struct must json serializable as we can not "convert" closures in jsonString
     *
     * @var bool
     */
    public $allowClosures = true;

    public function __construct(array|string $attributes = [], $config = [])
    {
        if (is_string($attributes)) {
            try {
                $encodedAttributes = Json::decode($attributes);
                if ($encodedAttributes) {
                    $attributes =$encodedAttributes;
                }
            } catch(\Exception) {
                \Yii::error('invalid json provided as struct', __METHOD__);
            }
        }
        parent::__construct($attributes, $config);
    }

    public function rules()
    {
        $rules = parent::rules();
        // as we are ian dynamic model context we must check if the (optional) attributes are set to prevent undefined errors
        if ($this->hasAttribute(DynamicFormModel::KEY_PROPERTIES)) {
            $rules[] = [[DynamicFormModel::KEY_PROPERTIES], 'validateStructProperties'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_INPUT)) {
            $rules[] = [[DynamicFormModel::KEY_INPUT], 'validateStructInput'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_RULES)) {
            $rules[] = [[DynamicFormModel::KEY_RULES], 'validateStructRules'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_NAME)) {
            $rules[] = [[DynamicFormModel::KEY_NAME], 'string'];
        }
        if ($this->hasAttribute(DynamicFormModel::KEY_FIELD_SET)) {
            $rules[] = [[DynamicFormModel::KEY_FIELD_SET], 'validateStructFieldset'];
        }
        return $rules;
    }

    /**
     * validate root 'properties'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return true|void
     */
    public function validateStructProperties($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $attributeValue = $this->$attribute;
        // if empty just return as anything here is optional
        if (empty($attributeValue)) {
            return true;
        }
        // if only one string, this is a property name and must be a valid php var name
        if (is_string($attributeValue)) {
            if ($this->validateVarname($attributeValue, $attribute)) {
                return true;
            }
        }
        #\Yii::debug($attributeValue);

        if (is_array($attributeValue)) {
            foreach ($attributeValue as $key => $value) {
                // if only string, this is a property name and must be a valid php var name
                if (is_string($value) && $this->validateVarname($value, $attribute)) {
                    continue;
                }
                // else: check the struct of the array and it's childs
                if (is_array($value)) {
                    // if we got an array, the key is the property name and must be a valid php var name
                    $this->validateVarname($key, $attribute);
                    foreach ($value as $childKey => $childValue) {
                        // validate input child
                        if ($childKey === DynamicFormModel::KEY_INPUT) {
                            $this->validateInputValue($childValue, $attribute);
                        }
                        // validate rules child
                        if ($childKey === DynamicFormModel::KEY_RULES) {
                            $this->validateRulesValue($childValue, $attribute);
                        }
                        // validate fieldset child
                        if ($childKey === DynamicFormModel::KEY_FIELD_SET) {
                            $this->validateFieldsetValue($childValue, $attribute);
                        }
                    }

                }
            }
            return;
        }

        $this->addError($attribute, 'type of ' . $attribute . ' must be: null, string or array');
    }

    /**
     *  validate root 'input'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructInput($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateInputValue($this->$attribute, $attribute);

    }

    /**
     * validate root 'rules'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructRules($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateRulesValue($this->$attribute, $attribute);
    }

    /**
     * validate root 'fieldset'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructFieldset($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateFieldsetValue($this->$attribute, $attribute);
    }

    /**
     * validate root 'formName'
     *
     * @param $attribute
     * @param $params
     * @param $validator
     * @return void
     */
    public function validateStructFormname($attribute, $params, $validator)
    {
        \Yii::debug("validate: " . $attribute);
        $this->validateFieldsetValue($this->$attribute, $attribute);
    }

    /**
     * validate value for one 'input' key
     *
     * @param $value
     * @param $attributeName
     * @return void
     */
    protected function validateInputValue($value, $attributeName)
    {
        if ($this->emptyOrString($value)) {
            return;
        }
        if (is_array($value)) {
            // TODO: validate the child items of the array
            return;
        }

        $this->addError($attributeName, 'type of input must be: null, string or array');

    }

    /**
     * validate value for one 'rules' key
     *
     * @param $value
     * @param $attributeNam
     * @return void
     */
    public function validateRulesValue($value, $attributeName)
    {
        if ($this->emptyOrString($value)) {
            return;
        }
        if (is_array($value)) {
            // TODO: validate the child items of the array
            return;
        }

        $this->addError($attributeName, 'type of rules must be: null, string or array');
    }

    /**
     * validate the value for a fieldset key
     *
     * @param $value
     * @param $attributeName
     * @return void
     */
    protected function validateFieldsetValue($value, $attributeName)
    {
        if (!is_string($value)) {
            $this->addError($attributeName, 'value for fileset must be a string');
        }
    }

    /**
     * validate if given value is a valid php var name
     *
     * @param $value
     * @param $attribute
     * @return bool
     */
    protected function validateVarname($value, $attribute)
    {
        if (preg_match('#^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$#', $value)) {
            return true;
        }
        $this->addError($attribute, "name must be valid php variable name");
        return false;
    }

    /**
     * check if value is empty or string
     * can be used for simple empty || string checks
     *
     * @param $value
     * @return bool
     */
    protected function emptyOrString($value)
    {
        if (empty($value) || is_string($value)) {
            return true;
        }
        return false;
    }
}