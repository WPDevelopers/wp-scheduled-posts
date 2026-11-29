import apiFetch from "@wordpress/api-fetch";
import { __ } from "@wordpress/i18n";
import { addQueryArgs } from "@wordpress/url";
import React, { useEffect, useState } from "react";
import ReactSelectWrapper, { addAllOption, getOptionsFlatten } from "./ReactSelectWrapper";
import { Option } from "./types";
import { summarize } from "./Helpers";
import CategorySelectWrapper from "./CategorySelect";

// `summary`: the box names what is picked (All categories / News, Tips) instead of showing tags under it.
const CategorySelect = ({ selectedPostType, onChange, showTags = false, summary = false }) => {
  const [categoryOptions, setCategoryOptions] = useState<Option[]>([]);
  const [selectedCategories, setSelectedCategories] = useState<Option[]>([]);

  useEffect(() => {
    const taxUrl = addQueryArgs("/wpscp/v1/get_tax_terms", {
      post_type: selectedPostType.map((item) => item.value),
    });

    apiFetch({
      path: taxUrl,
    }).then((data: []) => {
      setCategoryOptions(data);
      setSelectedCategories(addAllOption(data));
    });
  }, [selectedPostType]);  
  
  return (
    <>
      <CategorySelectWrapper
        options={categoryOptions}
        value={selectedCategories}
        onChange={(value) => {
            setSelectedCategories([...value]);
            onChange([...value]);
        }}
        placeholder={summary ? summarize(selectedCategories, __("All categories", "wp-scheduled-posts"), __("No categories", "wp-scheduled-posts")) : __("Select Category", "wp-scheduled-posts")}
        showTags={showTags}
      />
    </>
  );
};

export default CategorySelect;
